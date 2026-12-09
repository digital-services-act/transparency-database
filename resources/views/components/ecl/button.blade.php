@props([
    'label' => 'label',
    'priority' => 'primary',
    'type' => 'submit',
    'id' => false,
    'class' => null,
    'style' => null,
    'icon' => false,
    'icon_name' => 'corner-arrow',
])
<button @if($id)id="{{ $id }}" @endif class="ecl-button ecl-button--{{ $priority }} @if($class){{$class}} @endif" type="{{ $type }}" @if($style)style="{{$style}}"@endif>
    <span class="ecl-button__container">
        <span class="ecl-button__label" data-ecl-label="true">{!! $label !!}</span>
        @if($icon)
            <svg class="ecl-icon ecl-icon--xs ecl-icon--rotate-90 ecl-button__icon ecl-button__icon--after"
                focusable="false" aria-hidden="true" data-ecl-icon="">
                <x-ecl.icon :icon="$icon_name" />
            </svg>
        @endif
    </span>
</button>
