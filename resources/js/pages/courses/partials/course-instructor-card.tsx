import RatingStars from '@/components/rating-stars';

export interface CourseInstructorCardContent {
   heading: string;
   biography: string;
   photo: string;
   rating?: number | null;
}

const CourseInstructorCard = ({ card }: { card: CourseInstructorCardContent }) => {
   const paragraphs = card.biography
      .split(/\n+/)
      .map((paragraph) => paragraph.trim())
      .filter(Boolean);
   const rating = Number(card.rating);
   const showRating = Number.isFinite(rating) && rating > 0;

   return (
      <section className="rounded-2xl border border-[color:var(--ssu-gold)] bg-[#fffcf7] px-5 py-5 md:px-7 md:py-6">
         <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-start sm:gap-6">
            {card.photo ? (
               <img src={card.photo} alt="" className="size-48 shrink-0 rounded-full object-cover sm:size-56" />
            ) : null}

            <div className="w-full min-w-0 flex-1">
               <h2 className="bg-primary w-full rounded-full px-6 py-2 text-center text-base tracking-wide text-white uppercase sm:px-8 sm:text-lg md:text-xl">
                  {card.heading}
               </h2>

               {showRating ? (
                  <div className="mt-3 flex items-center justify-center gap-2">
                     <span className="text-primary text-lg font-semibold">{rating.toFixed(1)}</span>
                     <RatingStars
                        rating={rating}
                        starClass="h-5 w-5"
                        filledClass="fill-[color:var(--ssu-gold)] text-[color:var(--ssu-gold)]"
                        emptyClass="text-[color:var(--ssu-gold)]/35"
                     />
                  </div>
               ) : null}

               {paragraphs.length > 0 ? (
                  <div className="mt-3 space-y-2 text-[13px] leading-snug text-[#3a4654]">
                     {paragraphs.map((paragraph, index) => (
                        <p key={index}>{paragraph}</p>
                     ))}
                  </div>
               ) : null}
            </div>
         </div>
      </section>
   );
};

export default CourseInstructorCard;
