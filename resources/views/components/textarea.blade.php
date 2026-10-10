@props(['name', 'label' => null, 'value' => null, 'rows' => 4])
<div>
    @if($label)<label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">{{ $label }}</label>@endif
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->class(['field', 'border-red-400' => $errors->has($name)]) }}>{{ old($name, $value ?? trim((string) $slot)) }}</textarea>
    @error($name)<p class="field-error">{{ $message }}</p>@enderror
</div>
