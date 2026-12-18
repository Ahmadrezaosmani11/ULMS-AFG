<?php

declare(strict_types=1);

/**
 * User-facing message catalogue (NFR-19, SRS appendix D). Keys are rule codes or English sentences.
 * A sentence that is not listed here is printed as written, so new screens work before they get an entry.
 * A rule with a reason has the key RULE.REASON (RENEWAL_NOT_ALLOWED.OVERDUE).
 */
return [
    // sign-in and session
    'LOGIN_FAILED' => 'Email or password is incorrect.',
    'LOGIN_LOCKED' => 'After 5 failed attempts this account and device are locked for 15 minutes.',
    'You were signed out after a period of inactivity. Please sign in again.' => 'You were signed out after a period of inactivity. Please sign in again.',

    // business rules
    'NOT_FOUND' => 'No member was found for this scan or entry.',
    'CARD_INACTIVE' => 'This library card is no longer active.',
    'MEMBER_INACTIVE' => 'This membership is not active. The member can still return books.',
    'LOAN_LIMIT' => 'Loan limit reached. This member can have {max} books out. Remove a book to add another.',
    'OVERDUE_LOAN_BLOCK' => 'Overdue members cannot borrow or renew until the book is returned.',
    'LOST_CASE_BLOCK' => 'Borrowing is on hold until the lost book is replaced.',
    'COPY_UNAVAILABLE' => 'This copy is not available to borrow.',
    'COPY_RESERVED_FOR_OTHER' => 'This copy is on the hold shelf for another member.',
    'DUPLICATE_TITLE_LOAN' => 'This member already has a copy of this book.',
    'NO_OPEN_LOAN' => 'This copy has no open loan.',
    'RENEWAL_NOT_ALLOWED.LOAN_NOT_OPEN' => 'This loan is not open.',
    'RENEWAL_NOT_ALLOWED.OVERDUE' => 'This loan is overdue. Return the book first.',
    'RENEWAL_NOT_ALLOWED.MAX_RENEWALS' => 'This loan has reached the renewal limit.',
    'RENEWAL_NOT_ALLOWED.RESERVATION_PENDING' => 'Another member is waiting for this book.',
    'RENEWAL_NOT_ALLOWED.NO_EXTENSION' => 'Renewing now would not extend the due date.',
    'RESERVATION_NOT_ALLOWED.COPY_AVAILABLE' => 'A copy is available now. Check it out instead.',
    'RESERVATION_NOT_ALLOWED.NO_CIRCULATING_COPY' => 'No copy of this book is in circulation.',
    'RESERVATION_NOT_ALLOWED.TITLE_INACTIVE' => 'This title is inactive.',
    'DUPLICATE_ACTIVE_RESERVATION' => 'There is already an active reservation for this book.',
    'RESERVATION_NOT_ACTIVE' => 'This reservation is no longer active.',
    'USER_LOCKOUT_PROTECTED' => 'The last active system administrator cannot be deactivated or lose the administrator role.',
    'LOOKUP_IN_USE' => 'In use, cannot be removed',

    // validation
    'Please correct the highlighted fields.' => 'Please correct the highlighted fields.',
    'This field is required.' => 'This field is required.',
    '{label} must be at most {max} characters.' => '{label} must be at most {max} characters.',
    '{label} must be {min} to {max} characters.' => '{label} must be {min} to {max} characters.',
    '{label} must be a whole number from {min} to {max}.' => '{label} must be a whole number from {min} to {max}.',
    'Enter a whole number from {min} to {max}.' => 'Enter a whole number from {min} to {max}.',
    'Enter a valid email address.' => 'Enter a valid email address.',
    'Enter a date as YYYY-MM-DD.' => 'Enter a date as YYYY-MM-DD.',
    'Choose one of the listed values.' => 'Choose one of the listed values.',
    'Enter a reason of 10 to 1000 characters.' => 'Enter a reason of 10 to 1000 characters.',
    'This email is already in use.' => 'This email is already in use.',
    'This confirmation has expired. Please start again.' => 'This confirmation has expired. Please start again.',

    // passwords
    'Current password is incorrect.' => 'Current password is incorrect.',
    'Password must be at least 8 characters.' => 'Password must be at least 8 characters.',
    'Password must be at most 128 characters.' => 'Password must be at most 128 characters.',
    'Password must not be your email address.' => 'Password must not be your email address.',
    'This password is too common. Choose another one.' => 'This password is too common. Choose another one.',
    'The new password must be different from the current one.' => 'The new password must be different from the current one.',
    'The two passwords do not match.' => 'The two passwords do not match.',

    // HTTP errors
    '403' => 'You do not have access to this page.',
    '404' => 'We could not find that page.',
    '405' => 'This page does not accept that kind of request.',
    '413' => 'The request was too large.',
    '415' => 'This kind of content is not accepted.',
    '419' => 'Your form has expired. Reload the page and try again.',
    '422' => 'Please correct the highlighted fields.',
    '500' => 'Something went wrong on our side. Please give this request number to the library: {request_id}.',
    'Something went wrong.' => 'Something went wrong on our side.',
];
