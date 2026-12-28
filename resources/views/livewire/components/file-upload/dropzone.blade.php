@php
    $dropzoneHeading = $heading ?? trans_choice($grid ? 'common/uploads.add' : 'common/uploads.heading', $multiple ? 2 : 1);
@endphp

<flux:file-upload wire:model="uploads" :$multiple :accept="$acceptedTypes">
    {{-- The dropzone opens the file picker with a click, Enter, or Space. Its own text would also read out the hidden progress. --}}
    <flux:file-upload.dropzone
        :heading="$dropzoneHeading"
        :text="$limits"
        :inline="$inline && ! $grid"
        :with-progress="! $grid"
        :class="$grid ? 'aspect-square p-3! text-center [&>div:last-child>div+div]:text-xs' : ''"
        role="button"
        :aria-label="trim($dropzoneHeading.' '.$limits)"
    />
</flux:file-upload>
