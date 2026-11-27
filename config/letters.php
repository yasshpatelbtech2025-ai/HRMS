<?php

return [
    // Labour Identification Number printed on appointment letters (Shram Suvidha).
    'lin' => env('FIRM_LIN', '1-1622-0076-6'),

    // Srympex's PF and ESIC codes, on the Letter (New Labour Code).
    'pf_code' => env('FIRM_PF_CODE', 'KDMAL1942716000'),
    'esi_code' => env('FIRM_ESI_CODE', '35000443640000999'),
];
