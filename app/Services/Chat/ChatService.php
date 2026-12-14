<?php

namespace App\Services\Chat;

use App\Enums\ChatAttachmentType;
use App\Enums\ChatConversationType;
use App\Enums\ChatParticipantRole;
use App\Enums\EnrollmentAccessStatus;
use App\Events\ChatInboxUpdated;
use App\Events\ChatMessageSent;
use App\Mail\ChatMessageMail;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use App\Support\TransactionalMailSender;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChatService
{
    public function __construct(
        private ChatAccessService $access,
        private ChatPresenceService $presence,
        private TransactionalMailSender $mailSender,
        private \App\Services\MediaService $mediaService,
    ) {}

    public function syncEnrollmentAccess(User $user, Course $course, ?CourseEnrollment $enrollment = null): void
    {
        $hasAccess = $this->access->canAccessCourseMessaging($user, $course, $enrollment);

        if ($hasAccess) {
            $this->ensureGroupConversation($course);
            $this->ensureDirectConversation($user, $course);
            $this->setParticipantActiveForCourse($user, $course, true);
        } else {
            $this->setParticipantActiveForCourse($user, $course, false);
        }
    }

    public function syncActiveEnrollmentsForUser(User $user): void
    {
        CourseEnrollment::query()
            ->where('user_id', $user->id)
            ->with(['course', 'subscription'])
            ->chunkById(50, function ($enrollments) use ($user) {
                foreach ($enrollments as $enrollment) {
                    if ($enrollment->course) {
                        $this->syncEnrollmentAccess($user, $enrollment->course, $enrollment);
                    }
                }
            });
    }

    /**
     * Create/activate course group + direct threads for every enrollment that
     * currently qualifies for course messaging. Idempotent; does not delete history.
     *
     * @return array{synced: int, skipped: int, deactivated: int}
     */
    public function syncEligibleEnrollmentsForCourse(Course $course): array
    {
        $synced = 0;
        $skipped = 0;
        $deactivated = 0;

        $this->ensureGroupConversation($course);

        CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->with(['user', 'subscription'])
            ->chunkById(100, function ($enrollments) use ($course, &$synced, &$skipped, &$deactivated) {
                foreach ($enrollments as $enrollment) {
                    $student = $enrollment->user;
                    if (! $student || $student->role !== 'student') {
                        $skipped++;

                        continue;
                    }

                    $hadAccess = $this->access->canAccessCourseMessaging($student, $course, $enrollment);
                    $this->syncEnrollmentAccess($student, $course, $enrollment);

                    if ($hadAccess) {
                        $synced++;
                    } else {
                        $deactivated++;
                    }
                }
            });

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'deactivated' => $deactivated,
        ];
    }

    /**
     * Backfill messaging threads for every course this instructor owns.
     *
     * @return array{courses: int, synced: int, skipped: int, deactivated: int}
     */
    public function syncCoursesForInstructor(User $instructor): array
    {
        $totals = [
            'courses' => 0,
            'synced' => 0,
            'skipped' => 0,
            'deactivated' => 0,
        ];

        if ($instructor->role !== 'instructor' || ! $instructor->instructor_id) {
            return $totals;
        }

        Course::query()
            ->where('instructor_id', $instructor->instructor_id)
            ->orderBy('id')
            ->chunkById(50, function ($courses) use (&$totals) {
                foreach ($courses as $course) {
                    $result = $this->syncEligibleEnrollmentsForCourse($course);
                    $totals['courses']++;
                    $totals['synced'] += $result['synced'];
                    $totals['skipped'] += $result['skipped'];
                    $totals['deactivated'] += $result['deactivated'];
                }
            });

        return $totals;
    }

    public function ensureGroupConversation(Course $course): ChatConversation
    {
        $course->loadMissing('instructor.user');

        $conversation = ChatConversation::query()->firstOrCreate(
            [
                'type' => ChatConversationType::Group,
                'course_id' => $course->id,
            ],
            [
                'title' => 'Class: '.$course->title,
            ]
        );

        $instructorUser = $course->instructor?->user;
        if ($instructorUser) {
            $this->upsertParticipant($conversation, $instructorUser, ChatParticipantRole::Instructor, true);
        }

        CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->with(['user', 'subscription'])
            ->chunkById(100, function ($enrollments) use ($course, $conversation) {
                foreach ($enrollments as $enrollment) {
                    if (! $enrollment->user) {
                        continue;
                    }

                    if ($this->access->canAccessCourseMessaging($enrollment->user, $course, $enrollment)) {
                        $this->upsertParticipant($conversation, $enrollment->user, ChatParticipantRole::Student, true);
                    }
                }
            });

        return $conversation;
    }

    public function ensureDirectConversation(User $student, Course $course): ChatConversation
    {
        $course->loadMissing('instructor.user');

        $conversation = ChatConversation::query()->firstOrCreate(
            [
                'type' => ChatConversationType::Direct,
                'course_id' => $course->id,
                'student_user_id' => $student->id,
            ],
            [
                'title' => $course->title,
            ]
        );

        $this->upsertParticipant($conversation, $student, ChatParticipantRole::Student, true);

        $instructorUser = $course->instructor?->user;
        if ($instructorUser) {
            $this->upsertParticipant($conversation, $instructorUser, ChatParticipantRole::Instructor, true);
        }

        return $conversation;
    }

    public function openDirect(User $user, Course $course): ChatConversation
    {
        abort_unless($this->access->canAccessCourseMessaging($user, $course), 403);

        if ($this->access->isCourseInstructor($user, $course)) {
            abort(422, 'Instructors should open a student thread from the inbox.');
        }

        return $this->ensureDirectConversation($user, $course);
    }

    /**
     * @return list<array{id: int, name: string, email: string, course_id: int, course_title: string}>
     */
    public function searchEnrolledStudentsForInstructor(User $actor, string $query): array
    {
        abort_unless($actor->role === 'instructor' && $actor->instructor_id, 403);

        $needle = trim($query);
        if (mb_strlen($needle) < 2) {
            return [];
        }

        return CourseEnrollment::query()
            ->with(['user:id,name,email', 'course:id,title'])
            ->where($this->currentEnrollmentConstraint())
            ->whereHas('course', fn ($course) => $course->where('instructor_id', $actor->instructor_id))
            ->whereHas('user', function ($user) use ($needle) {
                $user->where('role', 'student')
                    ->where(function ($match) use ($needle) {
                        $match->where('name', 'like', '%'.$needle.'%')
                            ->orWhere('email', 'like', '%'.$needle.'%');
                    });
            })
            ->limit(40)
            ->get()
            ->unique(fn (CourseEnrollment $enrollment) => $enrollment->user_id.'-'.$enrollment->course_id)
            ->sortBy(fn (CourseEnrollment $enrollment) => mb_strtolower(($enrollment->user?->name ?? '').' '.($enrollment->course?->title ?? '')))
            ->take(20)
            ->map(fn (CourseEnrollment $enrollment) => [
                'id' => (int) $enrollment->user_id,
                'name' => (string) ($enrollment->user?->name ?? ''),
                'email' => (string) ($enrollment->user?->email ?? ''),
                'course_id' => (int) $enrollment->course_id,
                'course_title' => (string) ($enrollment->course?->title ?? ''),
            ])
            ->values()
            ->all();
    }

    public function openInstructorDirect(User $instructor, User $student, Course $course): ChatConversation
    {
        abort_unless($this->access->isCourseInstructor($instructor, $course), 403);
        abort_unless($student->role === 'student', 422);

        $enrolled = CourseEnrollment::query()
            ->where('user_id', $student->id)
            ->where('course_id', $course->id)
            ->where($this->currentEnrollmentConstraint())
            ->exists();

        abort_unless($enrolled, 403);

        return $this->ensureDirectConversation($student, $course);
    }

    public function searchStudentsForAcademy(User $actor, string $query): array
    {
        abort_unless($this->access->isAdmin($actor), 403);

        $needle = trim($query);
        if (mb_strlen($needle) < 2) {
            return [];
        }

        return User::query()
            ->where('role', 'student')
            ->where('id', '!=', $actor->id)
            ->where(function ($builder) use ($needle) {
                $builder->where('name', 'LIKE', '%'.$needle.'%')
                    ->orWhere('email', 'LIKE', '%'.$needle.'%');
            })
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'name', 'email'])
            ->map(fn (User $student) => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
            ])
            ->values()
            ->all();
    }

    public function openAcademy(User $actor, User $student): ChatConversation
    {
        abort_unless($this->access->canMessageStudentAsAcademy($actor, $student), 403);

        $conversation = ChatConversation::query()->firstOrCreate(
            [
                'type' => ChatConversationType::Academy,
                'student_user_id' => $student->id,
            ],
            [
                'course_id' => null,
                'title' => 'Academy',
                'academy_key' => 'student:'.$student->id,
            ],
        );

        if (blank($conversation->academy_key)) {
            $conversation->forceFill(['academy_key' => 'student:'.$student->id])->save();
        }

        $this->upsertParticipant($conversation, $actor, ChatParticipantRole::Admin, true);
        $this->syncAcademyParticipants($conversation);

        return $conversation;
    }

    public function openGroup(User $user, Course $course): ChatConversation
    {
        abort_unless($this->access->canAccessCourseMessaging($user, $course), 403);

        // Instructors/admins should refresh eligible student DMs for this course
        // without creating a bogus "DM" keyed to themselves as the student.
        if ($this->access->isCourseInstructor($user, $course) || $this->access->isAdmin($user)) {
            $this->syncEligibleEnrollmentsForCourse($course);

            return $this->ensureGroupConversation($course);
        }

        $conversation = $this->ensureGroupConversation($course);
        $this->syncEnrollmentAccess($user, $course);

        return $conversation;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function inboxFor(User $user, ?string $query = null, ?string $filter = null): array
    {
        if ($user->role === 'student') {
            $this->syncActiveEnrollmentsForUser($user);
        } elseif ($user->role === 'instructor') {
            $this->syncCoursesForInstructor($user);
        }

        if ($this->access->isAdmin($user)) {
            $items = $this->adminInbox($user);
        } else {
            $participantRows = ChatParticipant::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->with([
                    'conversation.course.instructor.user',
                    'conversation.student',
                    'conversation.messages' => fn ($q) => $q->latest('id')->limit(1)->with('sender:id,name'),
                ])
                ->get()
                ->sortByDesc(fn (ChatParticipant $p) => $p->conversation?->last_message_at ?? $p->conversation?->created_at)
                ->values();

            $items = $participantRows
                ->map(fn (ChatParticipant $participant) => $this->formatConversationListItem($participant, $user))
                ->filter()
                ->values()
                ->all();
        }

        return $this->filterInboxItems($items, $query, $filter);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function adminInbox(User $viewer): array
    {
        return ChatConversation::query()
            ->with([
                'course.instructor.user',
                'student:id,name',
                'messages' => fn ($q) => $q->latest('id')->limit(1)->with('sender:id,name'),
            ])
            ->latest('last_message_at')
            ->limit(200)
            ->get()
            ->map(fn (ChatConversation $conversation) => $this->formatConversationRow($conversation, $viewer))
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function filterInboxItems(array $items, ?string $query, ?string $filter): array
    {
        $filtered = collect($items);

        if ($filter === 'unread') {
            $filtered = $filtered->where('unread', true);
        } elseif ($filter === 'direct') {
            $filtered = $filtered->whereIn('type', [
                ChatConversationType::Direct->value,
                ChatConversationType::Academy->value,
            ]);
        } elseif ($filter === 'academy') {
            $filtered = $filtered->where('type', ChatConversationType::Academy->value);
        } elseif ($filter === 'group') {
            $filtered = $filtered->where('type', ChatConversationType::Group->value);
        }

        if (filled($query)) {
            $needle = mb_strtolower(trim($query));
            $filtered = $filtered->filter(function (array $item) use ($needle) {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $item['label'] ?? '',
                    $item['course_title'] ?? '',
                    $item['preview'] ?? '',
                    $item['preview_sender'] ?? '',
                ])));

                return str_contains($haystack, $needle);
            });
        }

        return $filtered->values()->all();
    }

    public function canView(User $user, ChatConversation $conversation): bool
    {
        if ($this->access->isAdmin($user)) {
            return true;
        }

        return ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();
    }

    public function canSend(User $user, ChatConversation $conversation): bool
    {
        if ($conversation->isAcademy()) {
            if ($this->access->isAdmin($user)) {
                return true;
            }

            $participant = ChatParticipant::query()
                ->where('chat_conversation_id', $conversation->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if (! $participant || $user->role !== 'student') {
                return false;
            }

            return ! ($conversation->isResolved());
        }

        if ($this->access->isAdmin($user)) {
            return true;
        }

        $participant = ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();

        if (! $participant) {
            return false;
        }

        $conversation->loadMissing('course');

        if (! $this->access->canAccessCourseMessaging($user, $conversation->course)) {
            return false;
        }

        if (
            $conversation->type === ChatConversationType::Direct
            && $conversation->isResolved()
            && $user->role === 'student'
        ) {
            return false;
        }

        return true;
    }

    public function canModerate(User $user, ChatConversation $conversation): bool
    {
        $conversation->loadMissing('course');

        return $this->access->canModerate($user, $conversation->course);
    }

    public function canDeleteMessage(User $user, ChatConversation $conversation, ChatMessage $message): bool
    {
        if ((int) $message->chat_conversation_id !== (int) $conversation->id) {
            return false;
        }

        if ((int) $message->user_id === (int) $user->id) {
            return true;
        }

        return $this->canModerate($user, $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    public function conversationPayload(
        ChatConversation $conversation,
        User $viewer,
        ?string $messageQuery = null,
    ): array {
        $conversation->load(['course.instructor.user', 'student:id,name,photo', 'pinnedMessage.sender:id,name,photo,role']);

        $messagesQuery = ChatMessage::query()
            ->where('chat_conversation_id', $conversation->id)
            ->with('sender:id,name,photo,role')
            ->orderBy('id');

        if (filled($messageQuery)) {
            $messagesQuery->where('body', 'like', '%'.addcslashes(trim($messageQuery), '%_\\').'%');
        }

        $messages = $messagesQuery
            ->limit(200)
            ->get()
            ->map(fn (ChatMessage $message) => $this->formatMessage($message, $viewer, $conversation))
            ->values()
            ->all();

        $this->markRead($conversation, $viewer);

        if ($conversation->isAcademy() && $this->access->isAdmin($viewer)) {
            $this->upsertParticipant($conversation, $viewer, ChatParticipantRole::Admin, true);
            $this->markRead($conversation, $viewer);
        }

        $participant = ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $viewer->id)
            ->first();

        $canModerate = $this->canModerate($viewer, $conversation);

        return [
            ...$this->formatConversationRow($conversation, $viewer, $participant),
            'messages' => $messages,
            'can_send' => $this->canSend($viewer, $conversation),
            'can_moderate' => $canModerate,
            'can_resolve' => $canModerate && in_array($conversation->type, [
                ChatConversationType::Direct,
                ChatConversationType::Academy,
            ], true),
            'can_pin' => $canModerate && $conversation->type === ChatConversationType::Group,
            'is_muted' => (bool) ($participant?->is_muted),
            'pinned_message' => $conversation->pinnedMessage
                ? $this->formatMessage($conversation->pinnedMessage, $viewer, $conversation)
                : null,
        ];
    }

    public function sendMessage(
        User $sender,
        ChatConversation $conversation,
        ?string $body,
        ?UploadedFile $attachment = null,
    ): ChatMessage {
        abort_unless($this->canSend($sender, $conversation), 403);

        if (blank($body) && ! $attachment) {
            abort(422, 'Please enter a message or attach a file.');
        }

        if ($conversation->isAcademy()) {
            $this->syncAcademyParticipants($conversation);
            $this->upsertParticipant(
                $conversation,
                $sender,
                $this->access->isAdmin($sender) ? ChatParticipantRole::Admin : ChatParticipantRole::Student,
                true,
            );
        }

        $message = DB::transaction(function () use ($sender, $conversation, $body, $attachment) {
            if (
                in_array($conversation->type, [ChatConversationType::Direct, ChatConversationType::Academy], true)
                && $conversation->isResolved()
                && $this->canModerate($sender, $conversation)
            ) {
                $conversation->update([
                    'resolved_at' => null,
                    'resolved_by' => null,
                ]);
            }

            $message = ChatMessage::create([
                'chat_conversation_id' => $conversation->id,
                'user_id' => $sender->id,
                'body' => $body,
            ]);

            if ($attachment) {
                $attachmentType = $this->detectAttachmentType($attachment);
                $url = $this->mediaService->addNewDeletePrev($message, $attachment, 'attachment');
                $message->update([
                    'attachment' => $url,
                    'attachment_name' => $attachment->getClientOriginalName(),
                    'attachment_type' => $attachmentType,
                ]);
            }

            $conversation->update(['last_message_at' => now()]);

            $this->markRead($conversation, $sender);

            return $message->fresh(['sender:id,name,photo,role']);
        });

        $senderId = $sender->id;
        $conversationId = $conversation->id;
        $messageId = $message->id;

        dispatch(function () use ($senderId, $conversationId, $messageId) {
            $sender = User::query()->find($senderId);
            $conversation = ChatConversation::query()->find($conversationId);
            $delivered = ChatMessage::query()->with('sender')->find($messageId);

            if (! $sender || ! $conversation || ! $delivered) {
                return;
            }

            app(ChatService::class)->notifyParticipants($sender, $conversation, $delivered);
        })->afterResponse();

        return $message;
    }

    public function resolveConversation(User $user, ChatConversation $conversation): void
    {
        abort_unless($this->canModerate($user, $conversation), 403);
        abort_unless(
            in_array($conversation->type, [ChatConversationType::Direct, ChatConversationType::Academy], true),
            422,
            'Only direct messages can be resolved.',
        );

        $conversation->update([
            'resolved_at' => now(),
            'resolved_by' => $user->id,
        ]);
    }

    public function reopenConversation(User $user, ChatConversation $conversation): void
    {
        abort_unless($this->canModerate($user, $conversation), 403);
        abort_unless(
            in_array($conversation->type, [ChatConversationType::Direct, ChatConversationType::Academy], true),
            422,
            'Only direct messages can be reopened.',
        );

        $conversation->update([
            'resolved_at' => null,
            'resolved_by' => null,
        ]);
    }

    public function pinMessage(User $user, ChatConversation $conversation, ChatMessage $message): void
    {
        abort_unless($this->canModerate($user, $conversation), 403);
        abort_unless($conversation->type === ChatConversationType::Group, 422, 'Only class chats support pinned messages.');
        abort_unless((int) $message->chat_conversation_id === (int) $conversation->id, 422);

        $conversation->update(['pinned_message_id' => $message->id]);
    }

    public function unpinMessage(User $user, ChatConversation $conversation): void
    {
        abort_unless($this->canModerate($user, $conversation), 403);

        $conversation->update(['pinned_message_id' => null]);
    }

    public function toggleMute(User $user, ChatConversation $conversation): bool
    {
        abort_unless($this->canView($user, $conversation), 403);
        abort_unless(! $this->access->isAdmin($user), 422, 'Admins cannot mute conversations.');

        $participant = ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $participant->update(['is_muted' => ! $participant->is_muted]);

        return (bool) $participant->fresh()->is_muted;
    }

    public function deleteMessage(User $user, ChatConversation $conversation, ChatMessage $message): void
    {
        abort_unless($this->canDeleteMessage($user, $conversation, $message), 403);

        DB::transaction(function () use ($conversation, $message) {
            if ((int) $conversation->pinned_message_id === (int) $message->id) {
                $conversation->update(['pinned_message_id' => null]);
            }

            $message->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function messagePayload(
        ChatMessage $message,
        User $viewer,
        ChatConversation $conversation,
    ): array {
        return $this->formatMessage($message, $viewer, $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxPreviewFor(
        ChatConversation $conversation,
        User $viewer,
    ): array {
        $conversation->loadMissing([
            'course.instructor.user',
            'student:id,name',
            'messages' => fn ($q) => $q->latest('id')->limit(1)->with('sender:id,name'),
        ]);

        $participant = ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $viewer->id)
            ->first();

        return $this->formatConversationRow($conversation, $viewer, $participant);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function messagesAfter(ChatConversation $conversation, User $viewer, int $afterId): array
    {
        return ChatMessage::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('id', '>', $afterId)
            ->with('sender:id,name,photo,role')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatMessage $message) => $this->formatMessage($message, $viewer, $conversation))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function messageForViewer(ChatMessage $message, User $viewer, ChatConversation $conversation): array
    {
        $message->loadMissing('sender:id,name,photo,role');

        return $this->formatMessage($message, $viewer, $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    public function messageBroadcastPayload(
        ChatMessage $message,
        ChatConversation $conversation,
    ): array {
        $message->loadMissing('sender:id,name,photo,role');

        return [
            'id' => $message->id,
            'body' => $message->body,
            'attachment' => $message->attachment,
            'attachment_name' => $message->attachment_name,
            'attachment_type' => $message->attachment_type?->value,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'sender' => [
                'id' => $message->sender?->id,
                'name' => $message->sender?->name,
                'photo' => $message->sender?->photo,
                'role' => $message->sender?->role,
            ],
            'is_pinned' => (int) ($conversation->pinned_message_id ?? 0) === (int) $message->id,
        ];
    }

    public function unreadCount(User $user): int
    {
        return $this->participantUnreadCount($user)
            + ($this->access->isAdmin($user) ? $this->untrackedAcademyUnreadCount($user) : 0);
    }

    private function participantUnreadCount(User $user): int
    {
        $latestMessageIds = ChatMessage::query()
            ->selectRaw('MAX(id) as id')
            ->whereNull('deleted_at')
            ->groupBy('chat_conversation_id');

        return ChatParticipant::query()
            ->where('chat_participants.user_id', $user->id)
            ->where('chat_participants.is_active', true)
            ->join('chat_conversations', 'chat_conversations.id', '=', 'chat_participants.chat_conversation_id')
            ->whereNotNull('chat_conversations.last_message_at')
            ->where(function ($query) {
                $query->whereNull('chat_participants.last_read_at')
                    ->orWhereColumn('chat_conversations.last_message_at', '>', 'chat_participants.last_read_at');
            })
            ->whereNotExists(function ($query) use ($user, $latestMessageIds) {
                $query->select(DB::raw(1))
                    ->fromSub($latestMessageIds, 'latest_message_ids')
                    ->join('chat_messages', 'chat_messages.id', '=', 'latest_message_ids.id')
                    ->whereColumn('chat_messages.chat_conversation_id', 'chat_conversations.id')
                    ->where('chat_messages.user_id', $user->id);
            })
            ->count();
    }

    private function untrackedAcademyUnreadCount(User $user): int
    {
        $latestMessageIds = ChatMessage::query()
            ->selectRaw('MAX(id) as id')
            ->whereNull('deleted_at')
            ->groupBy('chat_conversation_id');

        return ChatConversation::query()
            ->where('type', ChatConversationType::Academy)
            ->whereNotNull('last_message_at')
            ->whereDoesntHave('participants', fn ($query) => $query->where('user_id', $user->id))
            ->whereExists(function ($query) use ($user, $latestMessageIds) {
                $query->select(DB::raw(1))
                    ->fromSub($latestMessageIds, 'latest_message_ids')
                    ->join('chat_messages', 'chat_messages.id', '=', 'latest_message_ids.id')
                    ->whereColumn('chat_messages.chat_conversation_id', 'chat_conversations.id')
                    ->where('chat_messages.user_id', '!=', $user->id);
            })
            ->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function unreadPreviews(User $user): array
    {
        return ChatParticipant::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->with([
                'conversation.course.instructor.user',
                'conversation.student:id,name',
                'conversation.messages' => fn ($q) => $q->latest('id')->limit(1)->with('sender:id,name'),
            ])
            ->get()
            ->map(fn (ChatParticipant $participant) => $this->formatConversationListItem($participant, $user))
            ->filter(fn (?array $item) => is_array($item) && ($item['unread'] ?? false))
            ->values()
            ->all();
    }

    private function detectAttachmentType(UploadedFile $file): ChatAttachmentType
    {
        $mime = (string) $file->getMimeType();

        if (str_starts_with($mime, 'image/')) {
            return ChatAttachmentType::Image;
        }

        if (str_starts_with($mime, 'video/')) {
            return ChatAttachmentType::Video;
        }

        if ($mime === 'application/pdf') {
            return ChatAttachmentType::Pdf;
        }

        abort(422, 'Attachments must be an image, video, or PDF.');
    }

    private function safeBroadcast(object $event): void
    {
        if (config('broadcasting.default') === 'null') {
            return;
        }

        try {
            broadcast($event);
        } catch (\Throwable $e) {
            Log::warning('chat_broadcast_failed', [
                'event' => $event::class,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function notifyParticipants(User $sender, ChatConversation $conversation, ChatMessage $message): void
    {
        $this->ensureNotifyParticipants($conversation);

        $conversation->loadMissing(['course', 'student:id,name']);
        $message->loadMissing('sender:id,name,photo,role');

        $senderPayload = $this->messageBroadcastPayload($message, $conversation);

        $this->safeBroadcast(new ChatMessageSent(
            $conversation->id,
            $senderPayload,
            $sender->id,
        ));

        $recipients = ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', '!=', $sender->id)
            ->where('is_active', true)
            ->where('is_muted', false)
            ->with('user')
            ->get();

        foreach ($recipients as $participantRow) {
            $recipient = $participantRow->user;
            if (! $recipient instanceof User) {
                continue;
            }

            $inboxPreview = $this->inboxPreviewFor($conversation, $recipient);
            $unreadCount = $this->unreadCount($recipient);

            $this->safeBroadcast(new ChatInboxUpdated(
                $recipient->id,
                $inboxPreview,
                $unreadCount,
            ));

            if (
                filter_var($recipient->email, FILTER_VALIDATE_EMAIL)
                && $this->presence->shouldSendEmail($recipient, $conversation->id)
            ) {
                $recipientId = $recipient->id;
                $conversationId = $conversation->id;
                $messageId = $message->id;

                dispatch(function () use ($recipientId, $conversationId, $messageId) {
                    $recipient = User::query()->find($recipientId);
                    $conversation = ChatConversation::query()->find($conversationId);
                    $mailMessage = ChatMessage::query()->with('sender')->find($messageId);

                    if (! $recipient || ! $conversation || ! $mailMessage) {
                        return;
                    }

                    try {
                        app(TransactionalMailSender::class)->send(
                            $recipient,
                            new ChatMessageMail($conversation, $mailMessage),
                            'chat_new_message'
                        );
                    } catch (\Throwable $e) {
                        Log::warning('chat_new_message notify failed', [
                            'recipient_id' => $recipientId,
                            'conversation_id' => $conversationId,
                            'error' => $e->getMessage(),
                        ]);
                    }
                })->afterResponse();
            }
        }
    }

    private function ensureNotifyParticipants(ChatConversation $conversation): void
    {
        $conversation->loadMissing(['course.instructor.user', 'student']);

        if ($conversation->isAcademy()) {
            $this->syncAcademyParticipants($conversation);

            return;
        }

        if ($conversation->type === ChatConversationType::Direct) {
            if ($conversation->student) {
                $this->upsertParticipant($conversation, $conversation->student, ChatParticipantRole::Student, true);
            }

            $instructorUser = $conversation->course?->instructor?->user;
            if ($instructorUser) {
                $this->upsertParticipant($conversation, $instructorUser, ChatParticipantRole::Instructor, true);
            }

            return;
        }

        $instructorUser = $conversation->course?->instructor?->user;
        if ($instructorUser) {
            $this->upsertParticipant($conversation, $instructorUser, ChatParticipantRole::Instructor, true);
        }
    }

    private function syncAcademyParticipants(ChatConversation $conversation): void
    {
        if (! $conversation->isAcademy()) {
            return;
        }

        $conversation->loadMissing('student');

        if ($conversation->student) {
            $this->upsertParticipant($conversation, $conversation->student, ChatParticipantRole::Student, true);
        }

        User::query()
            ->where('role', 'admin')
            ->orderBy('id')
            ->each(function (User $admin) use ($conversation) {
                $this->upsertParticipant($conversation, $admin, ChatParticipantRole::Admin, true);
            });
    }

    private function markRead(ChatConversation $conversation, User $user): void
    {
        ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->update(['last_read_at' => now()]);
    }

    public function markConversationRead(ChatConversation $conversation, User $user): void
    {
        if ($this->canView($user, $conversation)) {
            $this->markRead($conversation, $user);
        }
    }

    private function currentEnrollmentConstraint(): \Closure
    {
        return function ($query): void {
            $query->whereNull('access_status')
                ->orWhereNotIn('access_status', [
                    EnrollmentAccessStatus::CANCELED->value,
                    EnrollmentAccessStatus::TRANSFERRED->value,
                ]);
        };
    }

    private function setParticipantActiveForCourse(User $user, Course $course, bool $active): void
    {
        $conversationIds = ChatConversation::query()
            ->where('course_id', $course->id)
            ->where(function ($query) use ($user) {
                $query->where('type', ChatConversationType::Group)
                    ->orWhere('student_user_id', $user->id);
            })
            ->pluck('id');

        if ($conversationIds->isEmpty()) {
            return;
        }

        ChatParticipant::query()
            ->where('user_id', $user->id)
            ->whereIn('chat_conversation_id', $conversationIds)
            ->update(['is_active' => $active]);
    }

    private function upsertParticipant(
        ChatConversation $conversation,
        User $user,
        ChatParticipantRole $role,
        bool $active,
    ): ChatParticipant {
        return ChatParticipant::query()->updateOrCreate(
            [
                'chat_conversation_id' => $conversation->id,
                'user_id' => $user->id,
            ],
            [
                'role' => $role,
                'is_active' => $active,
            ]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatConversationListItem(ChatParticipant $participant, User $viewer): ?array
    {
        $conversation = $participant->conversation;
        if (! $conversation) {
            return null;
        }

        return $this->formatConversationRow($conversation, $viewer, $participant);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatConversationRow(
        ChatConversation $conversation,
        User $viewer,
        ?ChatParticipant $participant = null,
    ): array {
        $latest = $conversation->messages->first();
        $participant ??= ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $viewer->id)
            ->first();

        $fromOther = $latest && (int) $latest->user_id !== (int) $viewer->id;
        $unread = $fromOther && (
            $participant
                ? ($participant->last_read_at === null || $latest->created_at->gt($participant->last_read_at))
                : ($conversation->isAcademy() && $this->access->isAdmin($viewer))
        );

        $label = $conversation->type === ChatConversationType::Group
            ? ($conversation->title ?? 'Class chat')
            : ($conversation->student?->name ?? 'Direct message');

        if ($conversation->isAcademy()) {
            $label = $this->access->isAdmin($viewer)
                ? ($conversation->student?->name ?? 'Student')
                : 'Academy';
        }

        if ($conversation->type === ChatConversationType::Direct && $conversation->course && $this->access->isCourseInstructor($viewer, $conversation->course)) {
            $label = $conversation->student?->name ?? 'Student';
        }

        if ($conversation->type === ChatConversationType::Direct && $viewer->role === 'student') {
            $label = 'Instructor — '.($conversation->course?->title ?? 'Course');
        }

        return [
            'id' => $conversation->id,
            'type' => $conversation->type->value,
            'course_id' => $conversation->course_id,
            'course_title' => $conversation->isAcademy() ? 'Academy' : $conversation->course?->title,
            'label' => $label,
            'last_message_at' => optional($conversation->last_message_at)?->toIso8601String(),
            'preview' => $latest?->body ?: $this->attachmentPreview($latest),
            'preview_sender' => $latest?->sender?->name,
            'unread' => (bool) $unread,
            'is_resolved' => $conversation->isResolved(),
            'is_muted' => (bool) ($participant?->is_muted),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(
        ChatMessage $message,
        User $viewer,
        ChatConversation $conversation,
    ): array {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'attachment' => $message->attachment,
            'attachment_name' => $message->attachment_name,
            'attachment_type' => $message->attachment_type?->value,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'sender' => [
                'id' => $message->sender?->id,
                'name' => $message->sender?->name,
                'photo' => $message->sender?->photo,
                'role' => $message->sender?->role,
            ],
            'is_mine' => (int) $message->user_id === (int) $viewer->id,
            'can_delete' => $this->canDeleteMessage($viewer, $conversation, $message),
            'is_pinned' => (int) ($conversation->pinned_message_id ?? 0) === (int) $message->id,
        ];
    }

    private function attachmentPreview(?ChatMessage $message): ?string
    {
        if (! $message?->attachment) {
            return null;
        }

        return match ($message->attachment_type) {
            ChatAttachmentType::Video => 'Video attachment',
            ChatAttachmentType::Pdf => 'PDF attachment',
            default => 'Image attachment',
        };
    }
}
