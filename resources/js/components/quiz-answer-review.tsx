import QuantityTakeoffBreakdown from '@/components/exam/quantity-takeoff-breakdown';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { CheckCircle2, XCircle } from 'lucide-react';
import { Renderer } from 'richtor';
import 'richtor/styles';

const parseJSON = (data: unknown): string[] => {
   if (typeof data === 'string') {
      try {
         const parsed = JSON.parse(data);
         return Array.isArray(parsed) ? parsed : [];
      } catch {
         return [];
      }
   }

   return Array.isArray(data) ? data : [];
};

const latestAnswer = (question: QuizQuestion): QuestionAnswer | null => {
   if (!question.answers || question.answers.length === 0) {
      return null;
   }

   return [...question.answers].sort((left, right) => Number(right.id) - Number(left.id))[0] ?? null;
};

const QuizAnswerReview = ({ quiz }: { quiz: SectionQuiz }) => {
   const revealCorrect = Boolean(quiz.reveal_correct_answers);

   return (
      <div className="space-y-4">
         {(quiz.quiz_questions ?? []).map((question, index) => {
            const answer = latestAnswer(question);
            const isCorrect = Boolean(answer?.is_correct);
            const userAnswers = answer ? parseJSON(answer.answers) : [];
            const correctAnswers = revealCorrect ? parseJSON(question.answer) : [];
            const options = question.type === 'boolean' ? ['True', 'False'] : parseJSON(question.options);
            const isTakeoff = question.type === 'quantity_takeoff';
            const takeoffPayload = (() => {
               if (!isTakeoff || !answer?.answers) {
                  return null;
               }
               const raw = answer.answers;
               if (typeof raw === 'string') {
                  try {
                     return JSON.parse(raw);
                  } catch {
                     return null;
                  }
               }
               return raw;
            })();

            return (
               <Card key={question.id} className={isCorrect ? 'border-l-4 border-l-green-500' : 'border-l-4 border-l-red-500'}>
                  <CardContent className="p-4">
                     <div className="mb-3 flex items-start justify-between gap-3">
                        <div className="flex min-w-0 flex-1 items-start gap-2">
                           <span className="font-semibold">{index + 1}.</span>
                           <div className="min-w-0 flex-1">
                              <Renderer value={question.title} />
                           </div>
                        </div>
                        <Badge variant={isCorrect ? 'default' : 'destructive'} className="ml-2 shrink-0">
                           {isCorrect ? <CheckCircle2 className="mr-1 h-3 w-3" /> : <XCircle className="mr-1 h-3 w-3" />}
                           {isCorrect ? 'Correct' : 'Wrong'}
                        </Badge>
                     </div>

                     {isTakeoff ? (
                        <div className="mt-2">
                           {takeoffPayload?.grading_breakdown ? (
                              <QuantityTakeoffBreakdown
                                 breakdown={takeoffPayload.grading_breakdown}
                                 linesCorrect={takeoffPayload.lines_correct}
                                 linesTotal={takeoffPayload.lines_total}
                                 viewer="student"
                              />
                           ) : (
                              <p className="text-muted-foreground text-sm">Quantity takeoff submission.</p>
                           )}
                        </div>
                     ) : (
                        <div className="space-y-2">
                           {options.map((option) => {
                              const isUserAnswer = userAnswers.includes(option);
                              const isCorrectAnswer = correctAnswers.includes(option);

                              return (
                                 <div
                                    key={option}
                                    className={`rounded-md border p-3 ${
                                       isCorrectAnswer || (isUserAnswer && isCorrect)
                                          ? 'border-green-500 bg-green-50 dark:bg-green-950/20'
                                          : isUserAnswer
                                            ? 'border-red-500 bg-red-50 dark:bg-red-950/20'
                                            : 'bg-muted/50'
                                    }`}
                                 >
                                    <div className="flex items-center justify-between gap-2">
                                       <span>{option}</span>
                                       <div className="flex items-center gap-2">
                                          {isUserAnswer && (
                                             <Badge variant="outline" className="text-xs">
                                                Your answer
                                             </Badge>
                                          )}
                                          {isCorrectAnswer && <CheckCircle2 className="h-4 w-4 text-green-600" />}
                                       </div>
                                    </div>
                                 </div>
                              );
                           })}
                           {!revealCorrect && !isCorrect && (
                              <p className="text-muted-foreground text-sm">The correct option stays unmarked while a retake is still available.</p>
                           )}
                        </div>
                     )}
                  </CardContent>
               </Card>
            );
         })}
      </div>
   );
};

export default QuizAnswerReview;
