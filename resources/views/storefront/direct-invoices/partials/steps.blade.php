@php
    $currentStep = $currentStep ?? 1;
@endphp
<nav class="np-direct-invoice__steps" aria-label="Payment progress">
    <ol>
        @foreach([1 => 'Review invoice', 2 => 'Secure payment', 3 => 'Confirmation'] as $step => $label)
            <li @class(['np-direct-invoice__step', 'is-current' => $step === $currentStep, 'is-complete' => $step < $currentStep]) @if($step === $currentStep) aria-current="step" @endif>
                <span class="np-direct-invoice__step-number">{{ $step < $currentStep ? "✓" : $step }}</span><span>{{ $label }}</span>
            </li>
        @endforeach
    </ol>
</nav>
