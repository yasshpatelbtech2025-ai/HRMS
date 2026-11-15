{{-- Top of each page: the firm's logo, name and address, or space for letterhead paper. --}}
@if ($letterhead)
    <div class="head">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="firm"><strong>{{ $firmName }}</strong>{{ $address }}</div>
    </div>
@else
    <div class="blank-head"></div>
@endif
