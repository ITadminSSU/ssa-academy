import Tabs from '@/components/tabs';
import { TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import LandingLayout from '@/layouts/landing-layout';
import { CourseHeroContent } from '@/lib/course-hero-text';
import { SharedData } from '@/types/global';
import { Head } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { ReactNode } from 'react';
import CourseHero from './partials/course-hero';
import CourseInstructorCard, { CourseInstructorCardContent } from './partials/course-instructor-card';
import CoursePreview from './partials/course-preview';
import CourseReviewCarousel from './partials/course-review-carousel';
import CourseReviews from './partials/course-reviews';
import Curriculum from './partials/curriculum';
import Details from './partials/details';
import Faqs from './partials/faqs';
import Overview from './partials/overview';
import UsExperience from './partials/us-experience';

export interface CourseDetailsProps extends SharedData {
   course: Course;
   enrollment: CourseEnrollment;
   watchHistory: WatchHistory | null;
   approvalStatus: CourseApprovalValidation;
   wishlists: CourseWishlist[];
   reviews: Pagination<CourseReview>;
   totalReviews: CourseTotalReview;
   subscriptionAccess?: SubscriptionAccess | null;
   canViewCurriculum?: boolean;
   launchOffer?: Record<string, unknown> | null;
   launchNotifySubscribed?: boolean;
   usExperiencePreview?: UsExperiencePublicGroup[];
   showUsExperience?: boolean;
   canViewUsExperiencePlans?: boolean;
   courseHero?: CourseHeroContent;
   instructorCard?: CourseInstructorCardContent | null;
}

const Show = ({
   course,
   system,
   translate,
   showUsExperience = false,
   canViewUsExperiencePlans = false,
   instructorCard = null,
}: CourseDetailsProps & { translate: any }) => {
   const { button, frontend } = translate;

   const tabs = [
      {
         value: 'overview',
         label: button.overview,
         Component: <Overview course={course} />,
      },
      {
         value: 'curriculum',
         label: button.curriculum,
         Component: <Curriculum course={course} />,
      },
      {
         value: 'us-experience',
         label: button.build_your_us_experience ?? 'Build Your US Experience',
         Component: <UsExperience />,
      },
      {
         value: 'details',
         label: button.details,
         Component: <Details course={course} />,
      },
      {
         value: 'faqs',
         label: button.faqs ?? 'FAQs',
         Component: <Faqs faqs={course.faqs} />,
      },
      {
         value: 'reviews',
         label: button.reviews,
         Component: <CourseReviews />,
      },
   ].filter((tab) => {
      if (tab.value === 'us-experience') {
         return showUsExperience;
      }

      if (tab.value === 'faqs') {
         return (course.faqs?.length ?? 0) > 0;
      }

      return true;
   });

   // Generate meta information for the course
   const pageTitle = course.meta_title || `${course.title} | ${system.fields?.name}`;
   const pageDescription = course.meta_description || course.short_description || course.description || frontend.learn_comprehensive_course;
   const pageKeywords =
      course.meta_keywords || `${course.title}, ${frontend.online_course_learning_lms}, ${system.fields?.keywords || 'SSU Academy'}`;
   const ogTitle = course.og_title || course.title;
   const ogDescription = course.og_description || pageDescription;
   const courseImage = course.thumbnail || '';
   const siteName = system.fields?.name;
   const siteUrl = window.location.href;

   return (
      <>
         <Head>
            <title>{pageTitle}</title>
            <meta name="description" content={pageDescription} />
            <meta name="keywords" content={pageKeywords} />
            <meta name="author" content={system.fields?.author || frontend.default_author} />

            {/* Open Graph Tags */}
            <meta property="og:type" content="article" />
            <meta property="og:url" content={siteUrl} />
            <meta property="og:title" content={ogTitle} />
            <meta property="og:description" content={ogDescription} />
            <meta property="og:site_name" content={siteName} />

            {/* Open Graph Image */}
            <meta property="og:image" content={courseImage} />
            <meta property="og:image:width" content="1200" />
            <meta property="og:image:height" content="630" />
            <meta property="og:image:alt" content={course.title} />

            {/* Twitter Card Tags */}
            <meta name="twitter:card" content="summary_large_image" />
            <meta name="twitter:title" content={ogTitle} />
            <meta name="twitter:description" content={ogDescription} />
            {courseImage && <meta name="twitter:image" content={courseImage} />}

            {/* Course-specific meta */}
            <meta name="course:title" content={course.title} />
            <meta name="course:level" content={course.level} />
            <meta name="course:language" content={course.language} />
            <meta name="course:price" content={course.price?.toString() || '0'} />
            <meta name="course:pricing_type" content={course.pricing_type} />
            {course.instructor && <meta name="course:instructor" content={course.instructor.user?.name || ''} />}

            {/* Schema.org structured data */}
            <script type="application/ld+json">
               {JSON.stringify({
                  '@context': 'https://schema.org',
                  '@type': 'Course',
                  name: course.title,
                  description: pageDescription,
                  image: courseImage,
                  provider: {
                     '@type': 'Organization',
                     name: siteName,
                     url: window.location.origin,
                  },
                  instructor: course.instructor
                     ? {
                          '@type': 'Person',
                          name: course.instructor.user?.name || '',
                       }
                     : undefined,
                  courseCode: course.slug,
                  educationalLevel: course.level,
                  inLanguage: course.language,
                  offers:
                     course.pricing_type === 'paid'
                        ? {
                             '@type': 'Offer',
                             price: course.price || 0,
                             priceCurrency: 'USD',
                             availability: 'https://schema.org/InStock',
                          }
                        : {
                             '@type': 'Offer',
                             price: 0,
                             priceCurrency: 'USD',
                             availability: 'https://schema.org/InStock',
                          },
               })}
            </script>
         </Head>

         <CourseHero course={course} />

         <div className="ssu-page-shell">
            <div className="container pt-8 pb-14">
               {(course.review_carousel?.length ?? 0) > 0 ? (
                  <div className="mb-8">
                     <CourseReviewCarousel images={course.review_carousel ?? []} />
                  </div>
               ) : null}

               <div className="grid grid-cols-1 items-start gap-7 md:grid-cols-3">
                  <div className="min-w-0 space-y-6 md:col-span-2">
                     <Tabs defaultValue="overview" className="ssu-surface-card relative z-10">
                        <div className="border-border/70 overflow-x-auto border-b px-3 py-3">
                           <TabsList className="flex h-auto w-max min-w-full justify-start gap-2 rounded-none bg-transparent p-0">
                              {tabs.map(({ label, value }) => (
                                 <TabsTrigger
                                    key={value}
                                    value={value}
                                    className="text-muted-foreground data-[state=active]:border-primary data-[state=active]:bg-primary data-[state=active]:text-primary-foreground relative overflow-hidden rounded-full border border-transparent bg-clip-padding px-4 py-2 text-sm font-medium whitespace-nowrap shadow-none data-[state=active]:shadow-none"
                                 >
                                    <span className="inline-flex items-center gap-2">
                                       {value === 'us-experience' && !canViewUsExperiencePlans ? <Lock className="h-3.5 w-3.5 shrink-0" /> : null}
                                       <span>{label}</span>
                                    </span>
                                 </TabsTrigger>
                              ))}
                           </TabsList>
                        </div>

                        {tabs.map(({ value, Component }) => (
                           <TabsContent key={value} value={value} className="m-0 p-5 md:p-6">
                              {Component}
                           </TabsContent>
                        ))}
                     </Tabs>

                     {instructorCard?.heading ? <CourseInstructorCard card={instructorCard} /> : null}
                  </div>

                  <div className="relative z-10 min-w-0 md:sticky md:top-[calc(4rem+var(--site-alert-offset,0px))] md:max-h-[calc(100dvh-4rem-var(--site-alert-offset,0px))] md:self-start md:overflow-y-auto">
                     <CoursePreview />
                  </div>
               </div>
            </div>
         </div>
      </>
   );
};

Show.layout = (page: ReactNode) => <LandingLayout children={page} customizable={false} />;

export default Show;
