@props(['name', 'label' => null, 'required' => false])
<div>
    @if($label)<label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">{{ $label }} @if($required)<span class="text-red-500">*</span>@endif</label>@endif
    <select id="{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes->class(['field', 'border-red-400' => $errors->has($name)]) }}>{{ $slot }}</select>
    @error($name)<p class="field-error">{{ $message }}</p>@enderror
</div>
