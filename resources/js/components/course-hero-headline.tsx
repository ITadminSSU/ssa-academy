import { heroHeadlineParts } from '@/lib/course-hero-text';

const keepHyphenatedWords = (text: string): string => text.replaceAll('-', '\u2011');

const CourseHeroHeadline = ({ headline, highlights }: { headline: string; highlights: string[] }) => {
   const lines = headline.split(/\r?\n/);

   return (
      <>
         {lines.map((line, lineIndex) => {
            const parts = heroHeadlineParts(line, highlights);

            return (
               <span key={lineIndex} className="block">
                  {parts.length === 0
                     ? '\u00A0'
                     : parts.map((part, index) => (
                          <span key={index} className={part.accent ? 'text-accent' : undefined}>
                             {keepHyphenatedWords(part.text)}
                          </span>
                       ))}
               </span>
            );
         })}
      </>
   );
};

export default CourseHeroHeadline;
