import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { ScrollArea } from '@/components/ui/scroll-area';
import { CoursePlayerProps } from '@/types/page';
import QuizAnswerReview from '@/components/quiz-answer-review';
import { usePage } from '@inertiajs/react';
import { Award, CheckCircle2, Eye, Target, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
   quiz: SectionQuiz;
   submission: QuizSubmission;
}

const QuizResultDialog = ({ quiz, submission }: Props) => {
   const [open, setOpen] = useState(false);
   const { props } = usePage<CoursePlayerProps>();
   const { translate } = props;
   const { frontend } = translate;

   const isPassed = submission.is_passed;
   const percentage = Math.round((submission.total_marks / quiz.total_mark) * 100);

   return (
      <Dialog open={open} onOpenChange={setOpen}>
         <DialogTrigger asChild>
            <Button variant="secondary" size="sm" className="text-sm">
               <Eye className="h-4 w-4" />
               <span>{frontend.result}</span>
            </Button>
         </DialogTrigger>
         <DialogContent className="max-w-4xl p-0">
            <ScrollArea className="max-h-[90vh] p-6">
               <DialogHeader>
                  <DialogTitle className="text-xl">{quiz.title}</DialogTitle>
               </DialogHeader>

               {/* Quiz Statistics */}
               <div className="grid grid-cols-2 gap-4">
                  <Card className={isPassed ? 'border-green-500' : 'border-red-500'}>
                     <CardContent className="flex items-center gap-2 p-4">
                        <Award className={`h-8 w-8 ${isPassed ? 'text-green-500' : 'text-red-500'}`} />
                        <div>
                           <p className="text-2xl font-bold">{percentage}%</p>
                           <p className="text-muted-foreground text-xs">Total Score</p>
                        </div>
                     </CardContent>
                  </Card>

                  <Card>
                     <CardContent className="flex items-center gap-3 p-4">
                        <Target className="h-8 w-8 text-blue-500" />
                        <div>
                           <p className="text-2xl font-bold">
                              {submission.total_marks}/{quiz.total_mark}
                           </p>
                           <p className="text-muted-foreground text-xs">{frontend.total_marks}</p>
                        </div>
                     </CardContent>
                  </Card>

                  <Card>
                     <CardContent className="flex items-center gap-3 p-4">
                        <CheckCircle2 className="h-8 w-8 text-green-500" />
                        <div>
                           <p className="text-2xl font-bold">{submission.correct_answers}</p>
                           <p className="text-muted-foreground text-xs">{frontend.correct_answers}</p>
                        </div>
                     </CardContent>
                  </Card>

                  <Card>
                     <CardContent className="flex items-center gap-3 p-4">
                        <XCircle className="h-8 w-8 text-red-500" />
                        <div>
                           <p className="text-2xl font-bold">{submission.incorrect_answers}</p>
                           <p className="text-muted-foreground text-xs">{frontend.incorrect_answers}</p>
                        </div>
                     </CardContent>
                  </Card>
               </div>

               <div className="mt-6 space-y-4">
                  <h3 className="text-lg font-semibold">Quiz Questions</h3>
                  <QuizAnswerReview quiz={quiz} />
               </div>
            </ScrollArea>
         </DialogContent>
      </Dialog>
   );
};

export default QuizResultDialog;
