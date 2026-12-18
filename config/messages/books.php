<?php

declare(strict_types=1);

/** Messages of the books module (titles, copies, catalogue lists). Rule codes need an entry; plain English keys are shown as they are. */
return [
    'BOOK_IN_USE' => 'This book cannot be deactivated while a copy is checked out or on the hold shelf, or a reservation is waiting.',
    'BOOK_INACTIVE' => 'This book is inactive. Reactivate it before adding copies.',
    'COPY_CHECKED_OUT' => 'This copy is on loan. It can be withdrawn after it is returned.',
    'COPY_FINAL' => 'This copy is no longer in circulation, so it cannot be changed.',
];
