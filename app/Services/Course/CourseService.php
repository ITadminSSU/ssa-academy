<?php

namespace App\Services\Course;

use App\Enums\CourseBillingModel;
use App\Enums\CourseStatusType;
use App\Enums\EnrollmentAccessStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLandingPage;
use App\Models\Instructor;
use App\Models\User;
use App\Notifications\CourseApprovalNotification;
use App\Services\LocalFileUploadService;
use App\Services\MediaService;
use App\Services\Payment\LaunchOfferService;
use App\Services\S3MultipartUploadService;
use App\Support\Database\SsuAcademyTableRegistry;
use App\Support\CourseHero;
use App\Support\CourseReviewCarousel;
use App\Support\DrywallLanding;
use App\Support\S3CompatibleStorage;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Carbon\Carbon;

class CourseService extends MediaService
{
   public function __construct(
      private CourseFinalExamService $courseFinalExamService,
   ) {}

   function getCheckoutCourse(string $id): Course
   {
      return Course::where('id', $id)->first();
   }

   function createCourse(array $data): Course
   {
      // Do not mass-assign the UploadedFile onto thumbnail — upload and store a short URL after create.
      $course = Course::create([
         ...collect($data)->except(['thumbnail'])->all(),
         'slug' => Str::slug($data['title']),
         'user_id' => Auth::user()->id,
         'course_type' => 'general',
      ]);

      if (! empty($data['thumbnail'])) {
         $course->update([
            'thumbnail' => $this->addNewDeletePrev($course, $data['thumbnail'], 'thumbnail'),
         ]);
      }

      return $course;
   }

   function updateCourse(string $id, array $data): Course
   {
      $course = Course::findOrFail($id);
      $tab = (string) ($data['tab'] ?? '');

      switch ($tab) {
         case 'basic':
            $this->courseFinalExamService->assertValidFinalExamLink(
               $data['final_exam_id'] ?? null,
               $course,
            );

            $wasComingSoon = $course->isComingSoon();
            $status = $data['status'] ?? $course->status;

            if ($status === CourseStatusType::COMING_SOON->value) {
               $data['launch_at'] = null;
            }

            if (! empty($data['launch_at'])) {
               $launchAt = Carbon::parse($data['launch_at']);

               if ($launchAt->isFuture() && in_array($status, [
                  CourseStatusType::DRAFT->value,
                  CourseStatusType::PENDING->value,
               ], true)) {
                  $status = CourseStatusType::UPCOMING->value;
               }
            }

            $previousLaunchAt = $course->launch_at?->toIso8601String();

            $course->fill(collect($data)->except(['tab'])->all());
            $course->status = $status;
            $course->slug = Str::slug($data['title']);
            $course->save();

            if ($previousLaunchAt !== $course->fresh()?->launch_at?->toIso8601String()) {
               $this->syncReservedSeatBalanceDates($course->fresh() ?? $course);
            }

            $this->notifyLaunchWaitlistIfPublished($course, $wasComingSoon, $status);
            break;

         case 'pricing':
            $billingModel = (string) ($data['billing_model'] ?? CourseBillingModel::ONE_TIME->value);
            $launchOfferEnabled = $billingModel === CourseBillingModel::PRE_REGISTER_SUBSCRIPTION->value;
            $pricing = [
               'pricing_type' => $data['pricing_type'],
               'billing_model' => $billingModel,
               'price' => $data['price'] ?? null,
               'discount' => (bool) ($data['discount'] ?? false),
               'discount_price' => $data['discount_price'] ?? null,
               'subscription_price' => $data['subscription_price'] ?? null,
               'expiry_type' => $data['expiry_type'],
               'expiry_duration' => $data['expiry_duration'] ?? null,
               'launch_offer_enabled' => $launchOfferEnabled,
               'launch_offer_starts_at' => $launchOfferEnabled ? ($data['launch_offer_starts_at'] ?? null) : null,
               'launch_offer_ends_at' => $launchOfferEnabled ? ($data['launch_offer_ends_at'] ?? null) : null,
               'launch_list_price' => $launchOfferEnabled ? ($data['launch_list_price'] ?? null) : null,
               'launch_offer_price' => $launchOfferEnabled ? ($data['launch_offer_price'] ?? null) : null,
               'launch_deposit_amount' => $launchOfferEnabled ? ($data['launch_deposit_amount'] ?? null) : null,
               'launch_balance_amount' => $launchOfferEnabled ? ($data['launch_balance_amount'] ?? null) : null,
               'launch_balance_grace_days' => $launchOfferEnabled ? ($data['launch_balance_grace_days'] ?? 5) : 5,
               'launch_subscription_trial_ends_at' => $launchOfferEnabled
                  ? ($data['launch_subscription_trial_ends_at'] ?? null)
                  : null,
               'launch_full_upfront_price' => $launchOfferEnabled ? ($data['launch_full_upfront_price'] ?? null) : null,
            ];

            if (Schema::hasColumn('courses', 'catalog_coupon_promo')) {
               $pricing['catalog_coupon_promo'] = (bool) ($data['catalog_coupon_promo'] ?? false);
               $pricing['catalog_coupon_off_remaining'] = $data['catalog_coupon_off_remaining'] ?? null;
            }

            if (Schema::hasColumn('courses', 'installment_price')) {
               $pricing['installment_price'] = $data['installment_price'] ?? null;
               $pricing['installment_months'] = $data['installment_months'] ?? null;
            }

            if (Schema::hasColumn('courses', 'choice_one_time_compare')) {
               $pricing['choice_one_time_compare'] = $data['choice_one_time_compare'] ?? null;
               $pricing['choice_recurring_compare'] = $data['choice_recurring_compare'] ?? null;
            }

            if (Schema::hasColumn('courses', 'choice_best_value')) {
               $badge = $data['choice_best_value'] ?? null;
               $pricing['choice_best_value'] = in_array($badge, ['recurring', 'one_time', 'none'], true) ? $badge : null;
            }

            $course->forceFill($pricing)->save();

            $this->syncReservedSeatBalanceDates($course->fresh() ?? $course);
            break;

         case 'info':
            // Info tab saves FAQs / requirements / outcomes through their own endpoints.
            break;

         case 'media':
            $media = [];

            if (array_key_exists('preview', $data)) {
               $media['preview'] = $data['preview'];
            }

            if (! empty($data['banner'])) {
               $media['banner'] = $this->addNewDeletePrev($course, $data['banner'], 'banner');
            }

            if (! empty($data['thumbnail'])) {
               $media['thumbnail'] = $this->addNewDeletePrev($course, $data['thumbnail'], 'thumbnail');
            }

            if ($media !== []) {
               $course->forceFill($media)->save();
            }
            break;

         case 'hero':
            $this->updateHero($course, $data);
            break;

         case 'review-carousel':
            $this->updateReviewCarousel($course, $data);
            break;

         case 'instructor-card':
            $this->updateInstructorCard($course, $data);
            break;

         case 'seo':
            $course->forceFill(collect($data)->only([
               'meta_title',
               'meta_keywords',
               'meta_description',
               'og_title',
               'og_description',
            ])->all())->save();
            break;

         case 'landing':
            $this->updateLandingPage($course, $data);
            break;

         case 'status':
            $wasComingSoon = $course->isComingSoon();
            $previousLaunchAt = $course->launch_at?->toIso8601String();
            $payload = collect($data)->only(['status', 'launch_at', 'feedback'])->all();

            if (($payload['status'] ?? null) === CourseStatusType::COMING_SOON->value) {
               $payload['launch_at'] = null;
            } elseif (($payload['status'] ?? null) === CourseStatusType::APPROVED->value && empty($payload['launch_at'])) {
               $payload['launch_at'] = null;
            }

            $course->forceFill($payload)->save();

            if ($previousLaunchAt !== $course->fresh()?->launch_at?->toIso8601String()) {
               $this->syncReservedSeatBalanceDates($course->fresh() ?? $course);
            }

            $this->notifyLaunchWaitlistIfPublished(
               $course,
               $wasComingSoon,
               $payload['status'] ?? $course->status,
            );

            if (array_key_exists('feedback', $data) && $data['feedback']) {
               $instructor = Instructor::find($course->instructor_id);
               $user = User::find($instructor->user_id);

               $user->notify(new CourseApprovalNotification($course, $data));
            }

            break;

         default:
            throw new \InvalidArgumentException("Unsupported course update tab [{$tab}].");
      }

      return $course->fresh() ?? $course;
   }

   /**
    * Keep reserved-seat balance open/deadline dates aligned with Basic-tab launch_at
    * (and current grace days) for every course.
    */
   private function syncReservedSeatBalanceDates(Course $course): void
   {
      $launchOffer = app(LaunchOfferService::class);

      if (! $course->launch_at && ! $launchOffer->isConfigured($course)) {
         return;
      }

      CourseEnrollment::query()
         ->where('course_id', $course->id)
         ->where('access_status', EnrollmentAccessStatus::RESERVED->value)
         ->whereNull('balance_paid_at')
         ->update([
            'balance_due_at' => $launchOffer->balanceDueAt($course),
            'balance_deadline_at' => $launchOffer->balanceDeadlineAt($course),
         ]);
   }

   private function notifyLaunchWaitlistIfPublished(Course $course, bool $wasComingSoon, string $newStatus): void
   {
      $fresh = $course->fresh();

      // Only email waitlist when the course actually leaves Coming Soon
      // (approved + launch date cleared or already past). Do not email while
      // status is approved but launch_at is still in the future.
      if (
         ! $fresh
         || ! $wasComingSoon
         || $newStatus !== CourseStatusType::APPROVED->value
         || $fresh->isComingSoon()
      ) {
         return;
      }

      app(CourseLaunchNotificationService::class)->notifyWaitlist($fresh);
   }

   function getCourses(array $data, ?User $user = null, bool $paginate = false): LengthAwarePaginator|Collection
   {
      $page = array_key_exists('per_page', $data) ? intval($data['per_page']) : 10;

      $courses = Course::with([
         'instructor.user',
         'course_category',
         'course_category_child',
         'sections.section_lessons',
         'sections.section_quizzes',
      ])
         ->withCount('reviews')
         ->withCount('enrollments')
         ->withAvg('reviews as average_rating', 'rating')
         ->when(array_key_exists('search', $data), function ($query) use ($data) {
            return $query->where('title', 'LIKE', '%' . $data['search'] . '%');
         })
         ->when(array_key_exists('category', $data) && $data['category'] !== 'all', function ($query) use ($data) {
            return $query->whereHas('course_category', function ($category) use ($data) {
               $category->where('slug', $data['category']);
            });
         })
         ->when(array_key_exists('category_child', $data) && $data['category_child'] && $data['category_child'] !== 'all', function ($query) use ($data) {
            return $query->whereHas('course_category_child', function ($child) use ($data) {
               $child->where('slug',  $data['category_child']);
            });
         })
         ->when(array_key_exists('status', $data) && $data['status'] !== 'all' && empty($data['catalog']), function ($query) use ($data) {
            return $query->where('status', $data['status']);
         })
         ->when(array_key_exists('level', $data) && $data['level'] !== 'all', function ($query) use ($data) {
            return $query->where('level', $data['level']);
         })
         ->when(array_key_exists('price', $data) && $data['price'] !== 'all', function ($query) use ($data) {
            return $query->where('pricing_type', $data['price']);
         })
         ->when(array_key_exists('language', $data) && $data['language'] !== 'all', function ($query) use ($data) {
            return $query->where('language', $data['language']);
         })
         ->when($user && $user->role === 'instructor', function ($query) use ($user) {
            return $query->where('instructor_id', $user->instructor_id);
         })
         ->when(!empty($data['catalog']), function ($query) use ($user) {
            return $query->listedInCatalog()->visibleInCatalog($user);
         })
         ->when(!empty($data['enrollment_open']), function ($query) {
            return $query->enrollmentOpen();
         })
         ->orderBy('created_at', 'desc');

      if ($paginate) {
         $result = $courses->paginate($page);
         app(CourseCouponService::class)->appendCatalogPromos($result);

         return $result;
      }

      $result = $courses->get();
      app(CourseCouponService::class)->appendCatalogPromos($result);

      return $result;
   }

   function getUserCourseById(string $id, User $user): ?Course
   {
      $course = Course::where('id', $id)->with([
         'faqs',
         'outcomes',
         'requirements',
         'instructor.user',
         'final_exam:id,title,slug',
         'live_classes',
         'assignments.submissions',
         'enrollments:id',
         'sections' => function ($query) use ($user) {
            $query->orderBy('sort')->orderBy('id')->with([
               'section_lessons.resources',
               'section_quizzes' => function ($quizzes) use ($user) {
                  $quizzes->with([
                     'quiz_questions' => function ($questions) use ($user) {
                        $questions->with(['answers' => function ($answers) use ($user) {
                           $answers->when($user, function ($query) use ($user) {
                              $query->where('user_id', $user->id)
                                 ->latest()
                                 ->limit(1);
                           });
                        }]);
                     },
                     'quiz_submissions' => function ($submissions) use ($user) {
                        $submissions->when($user, function ($query) use ($user) {
                           $query->where('user_id', $user->id)
                              ->latest()
                              ->limit(1);
                        });
                     }
                  ]);
               },
            ]);
         },
      ])->first();

      return $course;
   }

   function getGuestCourseById(string $id): Course
   {
      $course = Course::where('id', $id)
         ->withCount('enrollments')
         ->withAvg('reviews as average_rating', 'rating')
         ->with([
            'faqs',
            'outcomes',
            'requirements',
            'sections' => function ($query) {
               $query->orderBy('sort')->orderBy('id')->with([
                  'section_lessons',
                  'section_quizzes',
               ]);
            },
            'instructor' => function ($query) {
               $query->with([
                  'user',
                  'courses' => function ($query) {
                     $query->withCount('enrollments')
                        ->withCount('reviews')
                        ->withAvg('reviews as average_rating', 'rating');
                  }
               ])
                  ->withCount(['courses'])
                  ->tap(function ($query) {
                     $instructors = SsuAcademyTableRegistry::table('instructors');
                     $courseReviews = SsuAcademyTableRegistry::table('course_reviews');
                     $courses = SsuAcademyTableRegistry::table('courses');
                     $courseEnrollments = SsuAcademyTableRegistry::table('course_enrollments');

                     $query
                        ->selectRaw("(SELECT COUNT(*) FROM {$courseReviews}
                           INNER JOIN {$courses} ON {$courseReviews}.course_id = {$courses}.id
                           WHERE {$courses}.instructor_id = {$instructors}.id) as total_reviews_count")
                        ->selectRaw("(SELECT AVG(rating) FROM {$courseReviews}
                           INNER JOIN {$courses} ON {$courseReviews}.course_id = {$courses}.id
                           WHERE {$courses}.instructor_id = {$instructors}.id) as total_average_rating")
                        ->selectRaw("(SELECT COUNT(DISTINCT user_id) FROM {$courseEnrollments}
                           INNER JOIN {$courses} ON {$courseEnrollments}.course_id = {$courses}.id
                           WHERE {$courses}.instructor_id = {$instructors}.id) as total_enrollments_count");
                  });
            },
         ])->first();

      if ($course) {
         app(CourseCouponService::class)->appendCatalogPromos($course);
      }

      return $course;
   }

   /**
    * Keep a duration total for the public course page, then drop module and
    * lesson lists when the viewer is not allowed to see the curriculum.
    */
   function preparePublicCourseCurriculum(Course $course, bool $canView): Course
   {
      if (!$course->relationLoaded('sections')) {
         return $course;
      }

      $course->setAttribute('duration_seconds', $this->sumCurriculumDurationSeconds($course));

      if (!$canView) {
         $course->unsetRelation('sections');
         $course->setRelation('sections', collect());
      }

      return $course;
   }

   function sumCurriculumDurationSeconds(Course $course): int
   {
      if (!$course->relationLoaded('sections')) {
         return (int) ($course->duration_seconds ?? 0);
      }

      return (int) $course->sections->sum(function ($section) {
         $lessonSeconds = ($section->section_lessons ?? collect())->sum(function ($lesson) {
            return $this->durationToSeconds($lesson->duration ?? null);
         });

         $quizSeconds = ($section->section_quizzes ?? collect())->sum(function ($quiz) {
            $fromClock = $this->durationToSeconds($quiz->duration ?? null);

            if ($fromClock > 0) {
               return $fromClock;
            }

            return ((int) ($quiz->hours ?? 0) * 3600)
               + ((int) ($quiz->minutes ?? 0) * 60)
               + (int) ($quiz->seconds ?? 0);
         });

         return $lessonSeconds + $quizSeconds;
      });
   }

   private function durationToSeconds(?string $duration): int
   {
      $duration = trim((string) $duration);

      if ($duration === '' || $duration === '00:00:00') {
         return 0;
      }

      $parts = array_map('intval', explode(':', $duration));

      if (count($parts) === 3) {
         return ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];
      }

      if (count($parts) === 2) {
         return ($parts[0] * 60) + $parts[1];
      }

      return max(0, (int) $duration);
   }

   function lastSectionLessonSort(Course $course): array
   {
      $maxSectionSort = $course->sections->max('sort') ?? 0;
      $maxLessonSort = $course->sections->flatMap->section_lessons->max('sort') ?? 0;

      return [
         'lastSectionSort' => $maxSectionSort,
         'lastLessonSort' => $maxLessonSort,
      ];
   }

   function getCourseEnroll(string $courseId): ?CourseEnrollment
   {
      $user = Auth::user();
      if ($user) {
         return CourseEnrollment::where('course_id', $courseId)
            ->where('user_id', $user->id)
            ->first();
      } else {
         return null;
      }
   }

   function deleteCourse(string $id): void
   {
      $course = Course::find($id);
      $course->delete();
   }

   /**
    * Validate if a course is ready for approval based on content completeness
    *
    * @param Course $course The course object to validate
    * @return array Contains validation result with counts and approval status
    */
   function validateCourseForApproval(Course $course): array
   {
      // Initialize counts
      $sectionsCount = 0;
      $lessonsCount = 0;
      $quizzesCount = 0;
      $totalContent = 0;

      // Check if course has required basic information
      $hasThumbnail = !empty($course->thumbnail);

      // Calculate content counts if sections are loaded
      if ($course->sections) {
         $sectionsCount = $course->sections->count();

         // Get lessons count
         $lessonsCount = $course->sections->reduce(function ($carry, $section) {
            return $carry + ($section->section_lessons ? $section->section_lessons->count() : 0);
         }, 0);

         // Get quizzes count
         $quizzesCount = $course->sections->reduce(function ($carry, $section) {
            return $carry + ($section->section_quizzes ? $section->section_quizzes->count() : 0);
         }, 0);

         $totalContent = $sectionsCount + $lessonsCount;
      }

      // Pre-publish content requirements have been removed: a course can be
      // published/approved at any time regardless of sections, lessons,
      // outcomes, requirements, or thumbnail. Counts are still returned so the
      // content summary can be displayed for reference.
      $hasOutcomes = $course->outcomes && $course->outcomes->count() > 0;
      $hasRequirements = $course->requirements && $course->requirements->count() > 0;

      return [
         'approve_able' => true,
         'counts' => [
            'sections_count' => $sectionsCount,
            'lessons_count' => $lessonsCount,
            'quizzes_count' => $quizzesCount,
            'total_content_count' => $totalContent
         ],
         'has_requirements' => [
            'thumbnail' => $hasThumbnail,
            'min_sections' => $sectionsCount >= 1,
            'min_lessons' => $lessonsCount >= 1,
            'min_content' => $totalContent >= 1,
            'outcomes' => $hasOutcomes,
            'requirements' => $hasRequirements
         ],
         'validation_messages' => []
      ];
   }

   private function updateHero(Course $course, array $data): void
   {
      $previousVideo = $course->getRawOriginal('hero_video');
      $nextVideo = CourseHero::resolveVideo(
         (string) ($data['hero_video_source'] ?? 'link'),
         $data['hero_video_url'] ?? null,
         $data['hero_video_stored'] ?? null,
         is_string($previousVideo) ? $previousVideo : null,
      );
      $highlights = CourseHero::phrasesFromInput($data['hero_highlights'] ?? []);

      $course->forceFill([
         'hero_eyebrow' => CourseHero::blankToNull($data['hero_eyebrow'] ?? null),
         'hero_headline' => CourseHero::headlineText($data['hero_headline'] ?? null),
         'hero_highlights' => $highlights === [] ? null : $highlights,
         'hero_paragraph' => CourseHero::blankToNull($data['hero_paragraph'] ?? null),
         'hero_video' => $nextVideo,
      ])->save();

      if (is_string($previousVideo) && $previousVideo !== ''
         && ! S3CompatibleStorage::isExternalEmbedUrl($previousVideo)
         && ! S3CompatibleStorage::sameStoredObject($previousVideo, $nextVideo)) {
         $this->deleteStoredLandingVideo($previousVideo);
      }

      $photo = $data['hero_photo'] ?? null;

      if ($photo instanceof UploadedFile) {
         $url = $this->addSingleFile($course, $photo, 'hero-photo');
         $course->hero_photo = $url;
         $course->save();
         $this->deleteOlderHeroPhotos($course, $url);
      }
   }

   private function updateReviewCarousel(Course $course, array $data): void
   {
      $slides = array_values(is_array($data['slides'] ?? null) ? $data['slides'] : []);
      $known = CourseReviewCarousel::storedUrls($course->getRawOriginal('review_carousel'));
      $kept = [];

      foreach ($slides as $slide) {
         if (! is_array($slide)) {
            continue;
         }

         $upload = $slide['image'] ?? null;
         $existing = (string) ($slide['existing_url'] ?? '');
         $match = $existing !== '' ? CourseReviewCarousel::matchingIndex($known, $existing) : null;
         $matchedUrl = $match === null ? null : $known[$match];

         if ($match !== null) {
            unset($known[$match]);
            $known = array_values($known);
         }

         if ($upload instanceof UploadedFile) {
            $kept[] = $this->addSingleFile($course, $upload, 'review-carousel-'.Str::uuid());

            continue;
         }

         if ($matchedUrl === null) {
            continue;
         }

         $kept[] = $matchedUrl;
      }

      $course->review_carousel = $kept;
      $course->save();
      $this->deleteUnusedReviewCarouselImages($course, $kept);
   }

   /**
    * @param  list<string>  $keptUrls
    */
   private function deleteUnusedReviewCarouselImages(Course $course, array $keptUrls): void
   {
      $course->unsetRelation('media');

      $course->getMedia()->each(function ($media) use ($keptUrls) {
         $name = (string) $media->getCustomProperty('name');

         if (! str_starts_with($name, 'review-carousel-')) {
            return;
         }

         $storedUrl = media_storage_url($media);

         foreach ($keptUrls as $url) {
            if (S3CompatibleStorage::sameStoredObject($storedUrl, $url)) {
               return;
            }
         }

         $media->delete();
      });
   }

   private function updateInstructorCard(Course $course, array $data): void
   {
      $course->forceFill([
         'instructor_card_name' => CourseHero::blankToNull($data['instructor_card_name'] ?? null),
         'instructor_card_biography' => CourseHero::blankToNull($data['instructor_card_biography'] ?? null),
      ])->save();

      $photo = $data['instructor_card_photo'] ?? null;

      if ($photo instanceof UploadedFile) {
         $url = $this->addSingleFile($course, $photo, 'instructor-card-photo');
         $course->instructor_card_photo = $url;
         $course->save();
         $this->deleteInstructorCardPhotos($course, $url);

         return;
      }

      if (! empty($data['instructor_card_remove_photo'])) {
         $course->instructor_card_photo = null;
         $course->save();
         $this->deleteInstructorCardPhotos($course);
      }
   }

   private function deleteInstructorCardPhotos(Course $course, ?string $keptUrl = null): void
   {
      $course->unsetRelation('media');

      $course->getMedia()->each(function ($media) use ($keptUrl) {
         if ($media->getCustomProperty('name') !== 'instructor-card-photo') {
            return;
         }

         $storedUrl = media_storage_url($media);

         if ($keptUrl !== null && S3CompatibleStorage::sameStoredObject($storedUrl, $keptUrl)) {
            return;
         }

         $media->delete();
      });
   }

   private function deleteOlderHeroPhotos(Course $course, string $keptUrl): void
   {
      $course->unsetRelation('media');

      $course->getMedia()->each(function ($media) use ($keptUrl) {
         if ($media->getCustomProperty('name') !== 'hero-photo') {
            return;
         }

         $storedUrl = media_storage_url($media);

         if (! S3CompatibleStorage::sameStoredObject($storedUrl, $keptUrl)) {
            $media->delete();
         }
      });
   }

   private function updateLandingPage(Course $course, array $data): void
   {
      if (! DrywallLanding::isDrywallCourse($course)) {
         throw new \InvalidArgumentException('Landing page settings are only available for Drywall Estimating.');
      }

      $embed = DrywallLanding::sanitizeEmbed((string) ($data['embed_code'] ?? ''));

      if ($embed === null) {
         throw new \InvalidArgumentException('Paste the GoHighLevel iframe from api.leadconnectorhq.com.');
      }

      $landing = CourseLandingPage::query()->firstOrNew(['course_id' => $course->id]);
      $previousVideo = $landing->exists ? $landing->video_url : null;
      $previousSource = $landing->exists ? (string) $landing->video_source : 'link';
      $source = ($data['video_source'] ?? 'link') === 'upload' ? 'upload' : 'link';
      $videoUrl = $source === 'upload'
         ? DrywallLanding::storedReviewImage((string) ($data['video_url'] ?? ''))
         : ($data['video_url'] ?: null);

      if ($source === 'upload' && ($videoUrl === null || $videoUrl === '')) {
         throw new \InvalidArgumentException('Upload a video for the landing page.');
      }

      $landing->fill([
         'countdown_ends_at' => $data['countdown_ends_at'] ?? null,
         'video_source' => $source,
         'video_url' => $videoUrl,
         'video_duration' => $data['video_duration'] ?? '2:36',
         'coach_line' => $data['coach_line'] ?? 'Your coach · Professional engineer.',
         'embed_html' => $embed,
      ]);
      $landing->save();

      if ($previousSource === 'upload' && is_string($previousVideo) && $previousVideo !== ''
         && ($source !== 'upload' || ! S3CompatibleStorage::sameStoredObject($previousVideo, $videoUrl))) {
         $this->deleteStoredLandingVideo($previousVideo);
      }

      [$reviews, $keptImageUrls] = $this->storeLandingReviews($landing, $data['reviews'] ?? []);
      $landing->reviews = $reviews;
      $landing->save();
      $this->deleteUnusedReviewImages($landing, $keptImageUrls);

      if (! empty($data['hero_photo'])) {
         $landing->hero_photo = $this->addNewDeletePrev($landing, $data['hero_photo'], 'hero');
         $landing->save();
      }
   }

   /**
    * @param  array<int, mixed>  $submitted
    * @return array{0: list<array{type: string, quote: string, name: string, image: string|null}>, 1: list<string>}
    */
   private function storeLandingReviews(CourseLandingPage $landing, array $submitted): array
   {
      $reviews = [];
      $keptImageUrls = [];

      foreach (array_values($submitted) as $review) {
         if (! is_array($review)) {
            continue;
         }

         $type = ($review['type'] ?? '') === 'image' ? 'image' : 'written';
         $name = trim((string) ($review['name'] ?? ''));

         if ($type === 'image') {
            $upload = $review['image'] ?? null;
            $imageUrl = $upload instanceof UploadedFile
               ? $this->addSingleFile($landing, $upload, 'review-'.Str::uuid())
               : DrywallLanding::storedReviewImage((string) ($review['existing_image'] ?? ''));

            if ($imageUrl === null || $imageUrl === '') {
               continue;
            }

            $keptImageUrls[] = $imageUrl;
            $reviews[] = [
               'type' => 'image',
               'quote' => '',
               'name' => $name,
               'image' => $imageUrl,
            ];

            continue;
         }

         $quote = trim((string) ($review['quote'] ?? ''));

         if ($quote === '' && $name === '') {
            continue;
         }

         $reviews[] = [
            'type' => 'written',
            'quote' => $quote,
            'name' => $name,
            'image' => null,
         ];
      }

      return [$reviews, $keptImageUrls];
   }

   private function deleteStoredLandingVideo(string $url): void
   {
      if (! Schema::hasTable('chunked_uploads')) {
         return;
      }

      try {
         $upload = app(ProtectedMediaService::class)->findChunkedUpload($url);
      } catch (\Throwable $exception) {
         report($exception);

         return;
      }

      if (! $upload) {
         return;
      }

      try {
         $service = $upload->disk === 's3'
            ? new S3MultipartUploadService()
            : new LocalFileUploadService();
         $service->deleteFile($upload);
      } catch (\Throwable $exception) {
         report($exception);
      }

      if ($upload->exists) {
         $upload->delete();
      }
   }

   /**
    * @param  list<string>  $keptImageUrls
    */
   private function deleteUnusedReviewImages(CourseLandingPage $landing, array $keptImageUrls): void
   {
      $landing->unsetRelation('media');

      $landing->getMedia()->each(function ($media) use ($keptImageUrls) {
         $name = (string) $media->getCustomProperty('name');

         if (! str_starts_with($name, 'review-')) {
            return;
         }

         $storedUrl = media_storage_url($media);
         $kept = false;

         foreach ($keptImageUrls as $url) {
            if (S3CompatibleStorage::sameStoredObject($storedUrl, $url)) {
               $kept = true;
               break;
            }
         }

         if (! $kept) {
            $media->delete();
         }
      });
   }
}
