<?php

/*
|--------------------------------------------------------------------------
| Invoice
|--------------------------------------------------------------------------
|
| Srympex's own details printed on every tax invoice, and the default
| rates. Tax is IGST when the customer's GST number is from another state,
| CGST + SGST (half each) when it is from Srympex's state code.
|
*/

return [
    'issuer' => [
        'name' => 'SRYMPEX STAFFING PRIVATE LIMITED',
        'signatory' => 'For Srympex Staffing Pvt Ltd',
        'logo_text' => 'Srympex',
        'state_code' => '27',
        'details' => [
            'GST No' => '27ABACS5355A1ZM',
            'BANK' => 'HDFC Bank',
            'Bank A/C No' => '50200032502492',
            'IFSC Code' => 'HDFC0000068',
            'SAC Code' => '998519',
            'MSME No' => 'MH180010372',
            'LUT No' => 'AD270326115647Y',
            'Service Category' => 'Manpower Supplier',
            'State Code' => '27',
        ],
        'branch_address' => '208-209, 7X The Business Hub, Opp. K. J. Polytechnic, Bholav, Bharuch - 390002',
        'registered_address' => '1603, Prathmesh Tower, Link Road, Near Sailee Hospital, Borivali (W), Mumbai -400091',
        'phone' => '99041 98200',
        'email' => 'contact@srympex.com',
        'website' => 'www.srympex.com',
    ],

    // GST state codes, for the customer state of an imported invoice: "Gujarat (24)".
    'state_names' => [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana',
        '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand',
        '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '32' => 'Kerala', '33' => 'Tamil Nadu', '36' => 'Telangana', '37' => 'Andhra Pradesh',
    ],

    // Finance › Invoice › Import: the client invoice formats to choose before uploading (numbered as the format files),
    // each with the company its invoices belong to (matched by name; it can be changed on the form).
    'import_formats' => [
        'toesl-tata' => ['label' => '1. TOESL – Tata Chemicals', 'company' => 'Tata Chemicals - TOESL'],
        'toesl-rallis' => ['label' => '2. TOESL – Rallis', 'company' => 'Rallis SEZ - TOESL'],
        'laxmi-skilled' => ['label' => '3. Laxmi Organic – Skilled', 'company' => 'Laxmi Organic Industries Ltd'],
        'laxmi-unskilled' => ['label' => '4. Laxmi Organic – Unskilled', 'company' => 'Laxmi Organic Industries Ltd'],
        'gnal' => ['label' => '5. GNAL', 'company' => 'GNAL'],
        'rallis-india' => ['label' => '6. Rallis India (SEZ Direct)', 'company' => 'Rallis SEZ - Direct'],
        'trustin' => ['label' => '7. Trustin Tape', 'company' => 'Trustin Tape Pvt Ltd'],
        'godrej' => ['label' => '8. Godrej Agrovet', 'company' => 'Godrej Agrovet Limited'],
        'rallis-c44' => ['label' => '9. Rallis C-44 Direct', 'company' => 'Rallis C44 - Direct'],
        'wwss-vehicle' => ['label' => '10. WWSS – Vehicle', 'company' => null],
        'wwss-guest-house' => ['label' => '11. WWSS – Guest House', 'company' => null],
        'other' => ['label' => 'Other client invoice (any printed format)', 'company' => null],
    ],
    'service_charge_rate' => 8.5,
    'gst_rate' => 18,

    // "Employers PF Contribution @ 13%": 12% PF plus admin charges, of the PF wages.
    'pf_rate' => 13,

    // Invoice numbers already issued outside the HRMS (the highest on the clients' Excel invoices, November 2026):
    // Finance › Invoice numbers on after them.
    'issued_numbers' => ['26/27-364'],

    // Finance › Invoice: the standard descriptions (Invoice Descriptions.xlsx), offered as a choice on each line.
    // Words in brackets are for you to fill in (month, candidate, company, site).
    'descriptions' => [
        'Manpower & Others' => [
            'Manpower Supply Charges', 'Skilled Manpower Supply Charges', 'Unskilled Manpower Supply Charges',
            'Helper Fuel Feeding for the month of', 'Labour Supply', 'Employers PF Contribution @ 13%', 'Employers ESIC @ 3.25%',
            'PH Present wages for', 'Manpower Leaves', 'Manpower Overtime Charges', 'Site Exp ( Guest House )', 'Food Expense',
            'Food Gst Amount', 'WC Policy for Workers', 'Manpower Bonus Charges', 'Leaves Encashment',
            'P Tax- TOESL Gujarat for (Month) (No of Sites)', 'Professional fees for P Tax (Month)- TOESL Gujarat', 'PF Reimbursement for',
            'Full and Final of (candidate Name)',
        ],
        'Guest House Rent' => [
            'Guest House Rent for the month of',
            'REIMBURSEMENT ROOM RENT CHARGES FOR SITE EMPLOYEES AT (Company Name), (Site Address) SITE FOR THE MONTH OF (Month)',
        ],
        'Vehicle Hiring' => [
            'Vehicle Hiring Charges',
            'VEHICLE HIRING CHARGES AT (Company Name), (Site Address) SITE FOR MONTH OF (Month)',
        ],
    ],

    // SEZ customers: printed under the totals when the invoice is "SEZ / LUT".
    'sez_declaration' => 'Supply meant for supply to SEZ unit or SEZ developer for authorized operation under letter of undertaking without payment of IGST.',

    'terms' => [
        'Any discrepancies should be brought to our notice within 7 days of receipt',
        'Payment within 7 days of Receipts of Invoice',
        'Input tax credit is available to a taxable person/company against this copy',
        'Certified that the particulars given above are true and correct',
    ],
];
