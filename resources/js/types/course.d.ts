// course_categories.ts
interface CourseCategory extends TableCommon {
   title: string;
   slug: string;
   icon: string;
   logo: string;
   sort: number;
   status: number;
   show_in_nav?: boolean;
   keywords?: string;
   description?: string;
   thumbnail?: string;
   courses?: Course[];
   courses_count?: number;
   category_children?: CourseCategoryChild[];
}

// course_category_children.ts
interface CourseCategoryChild extends TableCommon {
   title: string;
   slug: string;
   icon: string;
   sort: number;
   status: number;
   keywords?: string;
   description?: string;
   course_category_id: number;
}

interface CatalogPromo {
   advertised: boolean;
   kind?: 'pre_register' | 'one_time' | 'upfront';
   list_price: number;
   deposit_amount: number;
   balance_amount: number;
   balance_with_coupon: number;
   total_with_coupon: number;
   full_upfront_price: number;
   full_upfront_with_coupon: number;
   subscription_price: number;
   window_end?: string | null;
}

// courses.ts
interface Course extends TableCommon {
   title: string;
   slug: string;
   short_description: string;
   hero_eyebrow?: string | null;
   hero_headline?: string | null;
   hero_highlights?: string[] | null;
   hero_paragraph?: string | null;
   hero_photo?: string | null;
   hero_video?: string | null;
   instructor_card_name?: string | null;
   instructor_card_biography?: string | null;
   instructor_card_photo?: string | null;
   review_carousel?: string[] | null;
   course_type: string;
   status: 'draft' | 'upcoming' | 'coming_soon' | 'pending' | 'rejected' | 'approved';
   video_copy_status?: 'copying' | 'failed' | null;
   video_copy_error?: string | null;
   launch_at?: string | null;
   is_coming_soon?: boolean;
   is_enrollment_open?: boolean;
   allow_staff_preview?: boolean;
   allow_internal_preview?: boolean;
   show_us_experience_variance?: boolean;
   can_preview_before_launch?: boolean;
   level: string;
   language?: string;
   pricing_type: string;
   billing_model?:
      | 'one_time'
      | 'subscription'
      | 'upfront_subscription'
      | 'pre_register_subscription'
      | 'installment_subscription'
      | 'one_time_or_monthly'
      | 'one_time_or_installment';
   subscription_price?: number | null;
   installment_price?: number | null;
   installment_months?: number | null;
   choice_one_time_compare?: number | null;
   choice_recurring_compare?: number | null;
   choice_best_value?: 'recurring' | 'one_time' | 'none' | null;
   launch_offer_enabled?: boolean;
   launch_offer_starts_at?: string | null;
   launch_offer_ends_at?: string | null;
   launch_list_price?: number | null;
   launch_offer_price?: number | null;
   launch_deposit_amount?: number | null;
   launch_balance_amount?: number | null;
   launch_balance_grace_days?: number | null;
   launch_subscription_trial_ends_at?: string | null;
   launch_full_upfront_price?: number | null;
   catalog_coupon_promo?: boolean;
   catalog_coupon_off_remaining?: number | null;
   catalog_promo?: CatalogPromo | null;
   stripe_product_id?: string | null;
   stripe_price_id?: string | null;
   stripe_ongoing_price_id?: string | null;
   audience: 'internal' | 'public' | 'both';
   price: number;
   discount?: number;
   discount_price?: number;
   drip_content: number;
   meta_title?: string;
   meta_keywords?: string;
   meta_description?: string;
   og_title?: string;
   og_description?: string;
   thumbnail?: string;
   banner?: string;
   preview?: string;
   reviews_count?: number;
   average_rating?: number;
   expiry_type?: 'lifetime' | 'limited_time';
   expiry_duration?: string;
   training_hours?: string | null;
   duration_seconds?: number;
   description?: string;
   requirements?: CourseRequirement[];
   outcomes?: CourseOutcome[];
   faqs?: CourseFaq[];
   user_id: number | string;
   reviews: CourseReview[];
   sections: CourseSection[];
   instructor: Instructor;
   enrollments: Enrollment[];
   enrollments_count?: number;
   instructor_id: number | string;
   live_classes: CourseLiveClass[];
   assignments: CourseAssignment[];
   course_category: CourseCategory;
   course_category_child?: CourseCategoryChild;
   course_category_id: number | string;
   course_category_child_id: number | string;
   final_exam_id?: number | string | null;
   final_exam?: Pick<Exam, 'id' | 'title' | 'slug'> | null;
   [key: string]: any;
}

// course_sections.ts
interface CourseSection extends TableCommon {
   title: string;
   sort: number;
   user_id: number;
   course_id: number;
   section_lessons: SectionLesson[];
   section_quizzes: SectionQuiz[];
}

// section_lessons.ts
interface LessonActivitySubmission extends TableCommon {
   attachment_type: 'url' | 'file';
   attachment_path: string;
   comment?: string;
   submitted_at: string;
   marks_obtained?: number | null;
   instructor_feedback?: string | null;
   status: string;
   attempt_number: number;
   section_lesson_id: number;
   user_id: number;
   grader_id?: number | null;
   lesson?: SectionLesson;
   student?: User;
   grader?: User;
}

interface LessonVideoPlayback {
   protected: boolean;
   stream_url: string;
   embed_url?: string;
   delivery: 'direct' | 'signed' | 'blob' | 'bunny_embed';
   expires_at: string | null;
   mime_type?: string;
   playback_token?: string | null;
}

interface SectionLesson extends TableCommon {
   title: string;
   sort: number;
   status: boolean;
   lesson_type: string;
   requires_submission?: boolean;
   activity_total_mark?: number | null;
   activity_pass_mark?: number | null;
   activity_retake?: number;
   activity_submissions?: LessonActivitySubmission[];
   lesson_src?: string;
   media_filename?: string | null;
   media_preview_url?: string | null;
   bunny_video_id?: string | null;
   stream_protected?: boolean;
   video_playback?: LessonVideoPlayback | null;
   lesson_provider?: string;
   embed_source?: string;
   thumbnail?: string;
   duration?: string;
   is_free: number;
   description?: string;
   summary?: string;
   course: Course;
   forums: CourseForum[];
   resources: LessonResource[];
   course_id: number;
   course_section_id: number;
   course_section: CourseSection;
}

// lesson_resources.ts
interface LessonResource extends TableCommon {
   title: string;
   type: string;
   resource: string;
   is_downloadable?: boolean;
   section_lesson_id: number;
}

// section_assignments.ts
interface CourseAssignment extends TableCommon {
   title: string;
   total_mark: number;
   pass_mark: number;
   retake: number;
   summary?: string;
   sample_project_type?: 'url' | 'file' | null;
   sample_project_path?: string | null;
   sample_downloaded?: boolean;
   deadline: string;
   late_submission: boolean;
   late_total_mark: number;
   late_deadline?: string;
   submissions: AssignmentSubmission[];
   course_id: number;
}

// assignment_submissions.ts
interface AssignmentSubmission extends TableCommon {
   attachment_type: 'url' | 'file';
   attachment_path: string;
   comment?: string | null;
   submitted_at: string;
   marks_obtained: number;
   instructor_feedback?: string | null;
   status: 'pending' | 'graded' | 'late' | 'resubmitted';
   attempt_number: number;
   is_late: boolean;
   course_assignment_id: number;
   user_id: number;
   graded_by?: number | null;
   assignment?: CourseAssignment;
   student?: User;
   grader?: User;
}

// section_quizzes.ts
interface SectionQuiz extends TableCommon {
   title: string;
   sort?: number;
   duration: string; // represents SQL TIME format 'HH:MM:SS'
   hours: number;
   minutes: number;
   seconds: number;
   total_mark: number;
   pass_mark: number;
   retake: number;
   drip_rule?: number | null;
   summary?: string | null;
   num_questions?: number | null;
   course_id: number;
   quiz_questions: QuizQuestion[];
   quiz_submissions: QuizSubmission[];
   reveal_correct_answers?: boolean;
   course_section_id: number;
   section_lesson_id: number;
}

// quiz_questions.ts
interface QuizQuestion extends TableCommon {
   title: string;
   type: string;
   options?: any; // Use a more specific type if possible
   answer?: any; // Use a more specific type if possible
   sort: number;
   section_quiz_id: number;
   answers: QuestionAnswer[];
   takeoff?: {
      pdf_url?: string | null;
      pdf_name?: string | null;
      drawings?: { file_name: string }[];
      line_count?: number;
      ready?: boolean;
      tolerance_percent?: number;
      tutorial_video?: { url: string; name: string } | null;
   };
}

// question_answers.ts
interface QuestionAnswer extends TableCommon {
   answers: any; // Use a more specific type if possible
   is_correct: boolean;
   user_id: number;
   quiz_question_id: number;
}

// quiz_submissions.ts
interface QuizSubmission extends TableCommon {
   attempts: number;
   correct_answers: number;
   incorrect_answers: number;
   total_marks: number;
   is_passed: boolean;
   section_quiz_id: number;
   user_id: number;
}

// course_forums.ts
interface CourseForum extends TableCommon {
   title: string;
   description: string;
   likes: { user_id: number }[];
   dislikes: { user_id: number }[];
   replies: CourseForumReply[];
   user: User;
   user_id: number;
   course_id: number;
   section_lesson_id: number;
   resolved_at?: string | null;
   resolved_by?: number | null;
   pinned_reply_id?: number | null;
   pinnedReply?: CourseForumReply | null;
   resolvedBy?: User | null;
}

// course_forum_replies.ts
interface CourseForumReply extends TableCommon {
   description: string;
   user: User;
   user_id: number;
   course_forum_id: number;
}

// course_reviews.ts
interface CourseReview extends TableCommon {
   review: string;
   rating: number;
   likes: { user_id: number }[];
   dislikes: { user_id: number }[];
   user: User;
   user_id: number;
   course_id: number;
}

interface CourseTotalReview {
   total_reviews: number;
   rating_distribution: {
      stars: number;
      percentage: number;
   }[];
}

// course_live_classes.ts
interface CourseLiveClass extends TableCommon {
   provider: string;
   class_topic: string;
   class_date_and_time: string;
   class_note?: string;
   additional_info?: any;
   course_id: number;
   instructor_id: number;
   instructor?: Instructor;
   course: Course;
}

// course_progress.ts
interface CourseProgress extends TableCommon {
   total_lessons: number;
   completed_lessons: number;
   progress_percentage: number;
   user_id: number;
   course_id: number;
}

// course_reviews.ts
interface CourseReview extends TableCommon {
   review: string;
   rating: number;
   review_type: string;
   user_id: number;
   course_id: number;
}

// review_like_dislikes.ts
interface ReviewLikeDislike extends TableCommon {
   reply: string;
   liked: boolean;
   disliked: boolean;
   user_id: number;
   course_review_id: number;
}

// course_coupons.ts
interface CourseCoupon extends TableCommon {
   code: string;
   discount_type: 'percentage' | 'fixed';
   discount: number;
   valid_from?: string;
   valid_to?: string;
   usage_type: 'limited' | 'unlimited';
   usage_limit?: number;
   used_count: number;
   is_active: boolean;
   show_on_catalog?: boolean;
   assigned_email?: string | null;
   assigned_emails?: string[];
   course_id: number;
   course: Course;
   course_coupon_label_id?: number | null;
   label?: { id: number; name: string; color: string } | null;
}

// course_cart.ts
interface CourseCart extends TableCommon {
   course: Course;
   user_id: number;
   course_id: number;
}

// enrollments.ts
interface CourseEnrollment extends TableCommon {
   enrollment_type: string;
   access_status?: EnrollmentAccessStatus;
   entry_date: string;
   expiry_date?: string;
   user_id: number;
   user: User;
   course_id: number;
   course: Course;
   completion?: CourseCompletion;
   watch_history?: WatchHistory;
   watch_history_id?: number | null;
   coupon_code?: string | null;
   payment_type?: string | null;
   subscription_status?: SubscriptionStatus | null;
   subscription_status_label?: string | null;
   can_keep_course?: boolean;
   access_retained?: boolean;
   subscription_expires_at?: string | null;
   deposit_amount?: number | null;
   deposit_paid_at?: string | null;
   balance_amount?: number | null;
   balance_due_at?: string | null;
   balance_deadline_at?: string | null;
   balance_paid_at?: string | null;
   forfeited_at?: string | null;
   launch_offer_cohort?: string | null;
}

// course_certificates.ts
interface CourseCertificate extends TableCommon {
   identifier: string;
   certificate_id?: string | null;
   verification_reference?: string | null;
   user_id: number;
   course_id: number;
}

// course_wishlists.ts
interface CourseWishlist extends TableCommon {
   user_id: number;
   course: Course;
   course_id: number;
}

// payment_gateways.ts
interface PaymentGateway extends TableCommon {
   identifier: string;
   currency: string;
   title: string;
   description?: string;
   keys: any; // Use a more specific type if possible
   model_name: string;
   test_model: boolean;
   status: boolean;
   is_addon: boolean;
}

// payment_histories.ts
interface PaymentHistory extends TableCommon {
   payment_type: string;
   amount: number;
   admin_revenue: number;
   instructor_revenue: number;
   tax: number;
   coupon: string;
   invoice: string;
   transaction_id: string;
   session_id: string;
   user_id: number;
   user: User;
   purchase_type: string;
   purchase_id: number;
   purchase: Course | Exam;
   meta: Record<string, unknown>;
   media: any[];
   refund_status?: 'paid' | 'refund_pending' | 'refunded';
   refund_notes?: string | null;
   audit_logs?: PaymentRefundAuditLog[];
}

interface PaymentRefundAuditLog {
   id: number;
   payment_history_id: number;
   changed_by_user_id: number;
   previous_status: string | null;
   new_status: string;
   previous_notes: string | null;
   new_notes: string | null;
   created_at: string;
   changed_by?: Pick<User, 'id' | 'name' | 'email'>;
}

interface VideoDetails {
   provider: string;
   video_id: string;
   title: string;
   thumbnail: string;
   video: string;
   embed_video: string;
   duration: string;
}

// watch_histories.ts
interface WatchHistory extends TableCommon {
   prev_watching_id: string | null;
   prev_watching_type: 'lesson' | 'quiz' | null;
   current_section_id: string;
   current_watching_id: string;
   current_watching_type: 'lesson' | 'quiz';
   next_watching_id: string | null;
   next_watching_type: 'lesson' | 'quiz' | null;
   completed_watching?: any[];
   lesson_watch_progress?: Record<string, { percent?: number; max_seconds?: number; duration_seconds?: number }> | null;
   completion_date: string;
   user_id: number;
   course_id: number;
}

// course_completion.ts
interface CourseCompletion {
   total_items: number;
   completed_items: number;
   completion: number;
}

// forums.ts
interface Forum extends TableCommon {
   user_id?: number;
   course_id?: number;
   parent_id: number;
   title?: string;
   description?: string;
   likes?: any[]; // JSON field for likes
   dislikes?: any[]; // JSON field for dislikes
}

// Add new interface for course requirements
interface CourseRequirement extends TableCommon {
   course_id: number;
   requirement: string | null;
   sort: number;
}

// Add new interface for course outcomes
interface CourseOutcome extends TableCommon {
   course_id: number;
   outcome: string | null;
   sort: number;
}

// Add new interface for course FAQs
interface CourseFaq extends TableCommon {
   course_id: number;
   question: string | null;
   answer: string | null;
   sort: number;
}

// Add new interface for course approval validation
interface CourseApprovalValidation {
   approve_able: boolean;
   counts: {
      sections_count: number;
      lessons_count: number;
      quizzes_count: number;
      total_content_count: number;
   };
   has_requirements: {
      thumbnail: boolean;
      min_sections: boolean;
      min_lessons: boolean;
      min_content: boolean;
      outcomes: boolean;
      requirements: boolean;
   };
   validation_messages: string[];
}

interface CompletedContent {
   id: number | string;
   type: string;
}
