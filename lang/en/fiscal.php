<?php

return [
    'mode' => 'Z report type',
    'mode_register' => 'Cash register (fiscal device)',
    'mode_day' => 'Whole day (override)',
    'mode_register_hint' => 'Till sales — added to invoices and e-commerce; goes into DDV-04, the cash desk and the books.',
    'mode_day_hint' => 'The day\'s total replaces the automatic amounts in the trade ledger (not posted).',
    'by_rate' => 'Turnover by rate (gross, incl. VAT)',
    'by_rate_hint' => 'From the Z report\'s tax groups. If you enter only the total, it is all 18%.',
    'cash' => 'Cash',
    'card' => 'Cards',
    'other' => 'Other',
    'device' => 'Fiscal device (ID)',
    'receipts' => 'Receipts',
    'amount_required' => 'Enter the turnover from the Z report.',
    'payments_exceed' => 'Payments (cash + cards + other) exceed the turnover.',
];
