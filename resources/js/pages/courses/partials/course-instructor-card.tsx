export interface CourseInstructorCardContent {
   heading: string;
   biography: string;
   photo: string;
}

const CourseInstructorCard = ({ card }: { card: CourseInstructorCardContent }) => {
   const paragraphs = card.biography
      .split(/\n+/)
      .map((paragraph) => paragraph.trim())
      .filter(Boolean);

   return (
      <section className="overflow-hidden rounded-2xl border border-[color:var(--ssu-gold)] bg-[#fffcf7]">
         <h2 className="bg-primary px-6 py-4 text-center text-xl tracking-wide text-white uppercase md:text-2xl">{card.heading}</h2>
         <div className="flex flex-col items-center gap-5 p-5 sm:flex-row sm:items-start md:p-6">
            {card.photo ? (
               <img src={card.photo} alt="" className="h-36 w-36 shrink-0 rounded-full object-cover sm:h-40 sm:w-40" />
            ) : null}
            {paragraphs.length > 0 ? (
               <div className="min-w-0 space-y-3 text-sm leading-relaxed text-[#3a4654] md:text-[15px]">
                  {paragraphs.map((paragraph, index) => (
                     <p key={index}>{paragraph}</p>
                  ))}
               </div>
            ) : null}
         </div>
      </section>
   );
};

export default CourseInstructorCard;
