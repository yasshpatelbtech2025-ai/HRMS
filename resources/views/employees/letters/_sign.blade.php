{{-- The signing block: closing line, "For <firm>", the stamp and signature (optional) and the signatory's title. --}}
<div class="sign" data-keep>
    @if ($closing)<p>{{ $closing }}</p>@endif
    <p style="margin:0"><b>{{ $for }}</b></p>
    @if ($image)<img src="{{ $image }}" alt="">@else<div class="space"></div>@endif
    <p style="margin:0"><b>{{ $role }}</b></p>
</div>
