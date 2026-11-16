<?php

/*
| Finance › Invoice: the firm's client invoice formats (resources/templates/invoices/*.xlsx, the
| clients' own Excel sheets). Each one is filled in on a form and downloaded as that same sheet.
|
| A format names, in the template's own cells:
|   no / date / total  the invoice number, invoice date and grand total cells (null when it has none);
|   customer           the cell whose text names the invoice in the list;
|   fields             header cells to fill in: cell => label, or [label, type] with type
|                      text (default), date, month (written as the 1st of the month), number;
|   blocks             the item rows. rows => [first, last] are the template's rows for them:
|                      as many rows as there are items are made, styled like the first one.
|                      serial: the column numbered 1, 2, 3 ... (carried on from block to block);
|                      columns: column => label, or [label, type], type text, number, month, or a
|                      formula "=E{r}*F{r}" ({r} the row; {name} a value of the row's params);
|                      kinds: rows are of one kind or another (supply, overtime) for the totals;
|   formulas           cells worked out again for the rows made: {first}/{last} the first/last item
|                      row of block 1 ({first:2} of block 2), {r:21} where template row 21 ends up,
|                      {sum:E:ot} the E cells of the overtime rows added up.
| Every other formula of the sheet (tax, grand total) moves with the rows, as in Excel.
*/

$address = fn (array $cells) => array_combine($cells, array_map(fn ($i) => 'Address line '.$i, range(1, count($cells))));

$rallisPeople = [
    'rows' => null, 'serial' => 'A',
    'columns' => [
        'B' => 'Name', 'C' => 'Designation', 'D' => ['Rate per day', 'number'], 'E' => ['Attendance', 'number'],
        'F' => ['Salary', '=D{r}*E{r}'], 'G' => ['OT hours', 'number'], 'H' => ['Total OT', '=G{r}*{ot_rate}'], 'I' => ['Total salary', '=F{r}+H{r}'],
    ],
    'params' => ['ot_rate' => 'OT rate per hour'],
];

return [
    // Standard descriptions (Invoice Descriptions sheet), offered as you type a description.
    'descriptions' => [
        'Manpower Supply Charges', 'Skilled Manpower Supply Charges', 'Unskilled Manpower Supply Charges',
        'Helper Fuel Feeding for the month of', 'Labour Supply', 'Employers PF Contribution @ 13%', 'Employers ESIC @ 3.25%',
        'PH Present wages for', 'Manpower Leaves', 'Manpower Overtime Charges', 'Site Exp ( Guest House )', 'Food Expense',
        'Food Gst Amount', 'WC Policy for Workers', 'Manpower Bonus Charges', 'Leaves Encashment',
        'P Tax- TOESL Gujarat for (Month) (No of Sites)', 'Professional fees for P Tax (Month)- TOESL Gujarat', 'PF Reimbursement for',
        'Full and Final of (candidate Name)', 'Guest House Rent for the month of',
        'REIMBURSEMENT ROOM RENT CHARGES FOR SITE EMPLOYEES AT (Company Name), (Site Address) SITE FOR THE MONTH OF (Month)',
        'Vehicle Hiring Charges', 'VEHICLE HIRING CHARGES AT (Company Name), (Site Address) SITE FOR MONTH OF (Month)',
    ],

    'formats' => [
        'toesl-tata' => [
            'name' => 'TOESL – Tata Chemicals (Mithapur)', 'file' => 'toesl-tata.xlsx',
            'no' => 'E5', 'date' => 'E6', 'customer' => 'A6', 'total' => 'G22',
            'fields' => ['A6' => 'Customer', 'A7' => 'Address line 1', 'A8' => 'Address line 2', 'A9' => 'Address line 3', 'A11' => 'Customer GST'],
            'blocks' => [[
                'title' => 'Staff', 'rows' => [17, 19], 'serial' => 'A',
                'columns' => ['B' => 'Name', 'C' => 'Designation', 'D' => ['Month', 'month'], 'E' => ['CTC', 'number'], 'F' => ['Service charge 5%', '=E{r}*5%'], 'G' => ['Amount', '=E{r}+F{r}']],
            ]],
            'formulas' => ['G20' => 'SUM(G{first}:G{last})'],
        ],

        'toesl-rallis' => [
            'name' => 'TOESL – Rallis India (Dahej SEZ)', 'file' => 'toesl-rallis.xlsx',
            'no' => 'E3', 'date' => 'E4', 'customer' => 'A5', 'total' => 'E32',
            'fields' => ['A4' => 'Customer', 'A5' => 'Site', 'A6' => 'Address line 1', 'A7' => 'Address line 2', 'A9' => 'Customer GST', 'A12' => 'State code'],
            'blocks' => [
                ['title' => 'Charges (service charge is added on these)', 'rows' => [15, 20], 'serial' => 'A', 'columns' => ['B' => ['Description', 'text', 'suggest'], 'E' => ['Amount', 'number']]],
                ['title' => 'Other charges (no service charge)', 'rows' => [24, 29], 'serial' => 'A', 'columns' => ['B' => ['Description', 'text', 'suggest'], 'E' => ['Amount', 'number']]],
            ],
            'formulas' => ['E21' => 'SUM(E{first}:E{last})', 'E30' => 'SUM(E{r:21}:E{last:2})'],
        ],

        'laxmi-skilled' => [
            'name' => 'Laxmi Organic – Skilled', 'file' => 'laxmi-skilled.xlsx',
            'no' => 'F3', 'date' => 'F4', 'customer' => 'A4', 'total' => 'G24',
            'fields' => ['A4' => 'Customer'] + $address(['A6', 'A7', 'A8', 'A9']) + ['A10' => 'State code', 'A11' => 'Customer GST', 'A12' => 'Duration', 'A13' => 'PO number'],
            'blocks' => [[
                'title' => 'Manpower', 'rows' => [15, 18], 'serial' => 'A',
                'columns' => ['B' => ['Description', 'text', 'suggest'], 'C' => 'Designation', 'D' => 'Unit', 'E' => ['Attendance', 'number'], 'F' => ['Per day rate', 'number'], 'G' => ['Amount', '=E{r}*F{r}']],
            ]],
            'formulas' => ['E19' => 'SUM(E{first}:E{last})', 'G19' => 'SUM(G{first}:G{last})'],
        ],

        'laxmi-unskilled' => [
            'name' => 'Laxmi Organic – Unskilled', 'file' => 'laxmi-unskilled.xlsx',
            'no' => 'F3', 'date' => 'F4', 'customer' => 'A4', 'total' => 'G21',
            'fields' => ['A4' => 'Customer'] + $address(['A6', 'A7', 'A8', 'A9']) + ['A10' => 'State code', 'A11' => 'Customer GST', 'A12' => 'Duration', 'A13' => 'PO number'],
            'blocks' => [[
                'title' => 'Manpower', 'rows' => [15, 16], 'serial' => 'A',
                'columns' => ['B' => ['Description', 'text', 'suggest'], 'C' => 'Designation', 'D' => 'Unit', 'E' => ['Attendance', 'number'], 'F' => ['Per day rate', 'number'], 'G' => ['Amount', '=E{r}*F{r}']],
            ]],
            'formulas' => ['E17' => 'SUM(E{first}:E{last})', 'G18' => 'SUM(G{first}:G{last})'],
        ],

        'gnal' => [
            'name' => 'GACL-NALCO Alkalies (GNAL)', 'file' => 'gnal.xlsx',
            'no' => 'G3', 'date' => 'G4', 'customer' => 'A4', 'total' => 'G22',
            'fields' => ['A4' => 'Customer', 'A6' => 'Address', 'A7' => 'State', 'A9' => 'State code', 'A11' => 'Customer GST', 'A13' => 'PO number', 'B14' => 'Table heading (with the month)'],
            'blocks' => [[
                'title' => 'Manpower', 'rows' => [15, 19], 'serial' => 'A',
                'columns' => ['B' => 'Designation', 'D' => ['Days', 'number'], 'E' => 'UOM', 'F' => ['Rate per day', 'number'], 'G' => ['Amount', '=D{r}*F{r}']],
            ]],
            'formulas' => ['G20' => 'SUM(G{first}:G{last})'],
        ],

        'rallis-sez' => [
            'name' => 'Rallis India – Dahej SEZ (EHS)', 'file' => 'rallis-sez.xlsx',
            'no' => 'G2', 'date' => 'G3', 'customer' => 'A3', 'total' => 'I30',
            'fields' => ['A3' => 'Customer', 'A5' => 'Address line 1', 'A6' => 'Address line 2', 'A7' => 'Customer GST', 'A9' => 'Duration'],
            'blocks' => [['title' => 'Staff'] + array_merge($rallisPeople, ['rows' => [14, 26]])],
            'formulas' => [
                'E27' => 'SUM(E{first}:E{last})', 'F27' => 'SUM(F{first}:F{last})', 'G27' => 'SUM(G{first}:G{last})', 'H27' => 'SUM(H{first}:H{last})',
                'I30' => 'SUM(I{first}:I{last})',
            ],
        ],

        'trustin-tape' => [
            'name' => 'Trustin Tape (SEZ)', 'file' => 'trustin-tape.xlsx',
            'no' => 'F3', 'date' => 'F4', 'customer' => 'A4', 'total' => 'G31',
            'fields' => ['A4' => 'Customer'] + $address(['A5', 'A6', 'A7', 'A8']) + ['A12' => 'Customer GST', 'B23' => 'Attendance total line', 'B24' => 'Overtime total line'],
            'blocks' => [
                [
                    'title' => 'Manpower and overtime', 'rows' => [15, 22], 'serial' => 'A', 'kinds' => ['supply' => 'Manpower', 'ot' => 'Overtime'],
                    'columns' => ['B' => ['Description', 'text', 'suggest'], 'C' => 'Designation', 'D' => ['Month', 'month'], 'E' => ['Attendance / OT hours', 'number'], 'F' => ['Rate', 'number'], 'G' => ['Amount', '=E{r}*F{r}']],
                ],
                ['title' => 'Other lines (arrears ...)', 'rows' => [25, 26], 'serial' => 'A', 'columns' => ['B' => ['Description', 'text', 'suggest'], 'G' => ['Amount', 'number']]],
            ],
            'formulas' => [
                'E23' => '{sum:E:supply}', 'G23' => '{sum:G:supply}', 'E24' => '{sum:E:ot}', 'G24' => '{sum:G:ot}',
                'G27' => 'G{r:23}+G{r:24}+SUM(G{first:2}:G{last:2})',
            ],
        ],

        'godrej' => [
            'name' => 'Godrej Agrovet (Dahej)', 'file' => 'godrej.xlsx',
            'no' => 'F5', 'date' => 'F6', 'customer' => 'A6', 'total' => 'G32',
            'fields' => ['A6' => 'Customer'] + $address(['A8', 'A9', 'A10']) + ['A11' => 'Customer GST', 'A14' => 'State code', 'B27' => 'Attendance total line', 'B28' => 'Overtime total line'],
            'blocks' => [[
                'title' => 'Labour supply and overtime', 'rows' => [17, 26], 'serial' => 'A', 'kinds' => ['supply' => 'Labour supply', 'ot' => 'Overtime'],
                'columns' => ['B' => ['Description', 'text', 'suggest'], 'C' => 'Designation', 'D' => 'Location', 'E' => ['Attendance / OT hours', 'number'], 'F' => ['Per day rate', 'number'], 'G' => ['Amount', '=E{r}*F{r}']],
            ]],
            'formulas' => ['E27' => '{sum:E:supply}', 'G27' => '{sum:G:supply}', 'E28' => '{sum:E:ot}', 'G28' => '{sum:G:ot}'],
        ],

        'rallis-c44' => [
            'name' => 'Rallis India – C-44 (direct)', 'file' => 'rallis-c44.xlsx',
            'no' => 'G2', 'date' => 'G3', 'customer' => 'A3', 'total' => 'I21',
            'fields' => ['A3' => 'Customer', 'A5' => 'Address line 1', 'A6' => 'Address line 2', 'A8' => 'Customer GST', 'A9' => 'State code', 'A10' => 'Customer LUT', 'A11' => 'PO number'],
            'blocks' => [['title' => 'Staff'] + array_merge($rallisPeople, ['rows' => [16, 18]])],
            'formulas' => ['I19' => 'SUM(I{first}:I{last})'],
        ],

        'wwss-vehicle' => [
            'name' => 'Thermax WWSS – Vehicle hiring', 'file' => 'wwss-vehicle.xlsx',
            'no' => 'E4', 'date' => 'E5', 'customer' => 'A11', 'total' => 'E22',
            'fields' => ['A4' => 'Bill to'] + $address(['A5', 'A6', 'A7']) + ['A8' => 'Bill-to GST', 'A11' => 'Ship to', 'A12' => 'Ship-to address line 1', 'A13' => 'Ship-to address line 2', 'A14' => 'PO number and SAC'],
            'blocks' => [['title' => 'Charges', 'rows' => [16, 19], 'serial' => 'A', 'columns' => ['B' => ['Description', 'text', 'suggest'], 'E' => ['Amount', 'number']]]],
            'formulas' => ['E20' => 'SUM(E{first}:E{last})'],
        ],

        'wwss-guest-house' => [
            'name' => 'Thermax WWSS – Guest house rent', 'file' => 'wwss-guest-house.xlsx',
            'no' => 'E4', 'date' => 'E5', 'customer' => 'A11', 'total' => 'E22',
            'fields' => ['A4' => 'Bill to'] + $address(['A5', 'A6', 'A7']) + ['A8' => 'Bill-to GST', 'A11' => 'Ship to', 'A12' => 'Ship-to address line 1', 'A13' => 'Ship-to address line 2', 'A14' => 'PO number and SAC'],
            'blocks' => [['title' => 'Charges', 'rows' => [16, 19], 'serial' => 'A', 'columns' => ['B' => ['Description', 'text', 'suggest'], 'E' => ['Amount', 'number']]]],
            'formulas' => ['E20' => 'SUM(E{first}:E{last})'],
        ],

        'wwss-manpower-annexure' => [
            'name' => 'Thermax WWSS – Manpower annexure', 'file' => 'wwss-manpower-annexure.xlsx', 'annexure' => true,
            'no' => null, 'date' => null, 'customer' => 'D5', 'total' => 'G27',
            'fields' => ['D5' => 'Site', 'D6' => 'Company'],
            'blocks' => [
                ['title' => 'Employees', 'rows' => [8, 20], 'serial' => 'D', 'columns' => ['E' => 'Employee name', 'F' => ['Present days', 'number'], 'G' => ['CTC', 'number'], 'H' => 'Remarks']],
                ['title' => 'Other lines (arrears ...)', 'rows' => [21, 22], 'columns' => ['E' => ['Description', 'text', 'suggest'], 'G' => ['Amount', 'number']]],
            ],
            'formulas' => ['F23' => 'SUM(F{first}:F{last})', 'G23' => 'SUM(G{first}:G{last:2})'],
        ],

        'wwss-guest-house-annexure' => [
            'name' => 'Thermax WWSS – Guest house annexure', 'file' => 'wwss-guest-house-annexure.xlsx', 'annexure' => true,
            'no' => null, 'date' => null, 'customer' => 'D5', 'total' => 'F12',
            'fields' => ['D5' => 'Site', 'D6' => 'Company', 'D9' => 'Description', 'F9' => ['Room rent', 'number']],
            'blocks' => [],
            'formulas' => [],
        ],
    ],
];
