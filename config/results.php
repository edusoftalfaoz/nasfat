<?php

return [
    /*
    | What the "average" figure stored with each subject result means:
    |   class   = the average of every student's total in that class (the original behaviour)
    |   student = that student's total divided by the number of score columns (e.g. CA1+CA2+Exam / 3)
    | Set RESULT_AVERAGE_MODE in .env. If unsure, look at the label printed on a report card.
    */
    'average_mode' => env('RESULT_AVERAGE_MODE', 'class'),
];
