{{-- Labour code: Form 13, register of workers, wages, overtime, fine and deduction for damage / loss (with attendance). --}}
@include('compliance.forms.sheets._lc-wages', ['lines' => [['Form 13', 'h1'], ['Register of Workers, Wages, Overtime, Fine, Deduction for Damage/Loss', 'sub']], 'attendance' => true])
