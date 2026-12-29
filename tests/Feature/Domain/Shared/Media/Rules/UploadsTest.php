<?php

declare(strict_types=1);

use App\Domain\Shared\Media\Rules\Uploads;
use App\Livewire\Components\FileUpload;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

test('stored items and uploads that pass the rules pass', function (): void {
    $upload = Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('uploads', UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'))->get('items')[0];
    $stored = ['uuid' => 'stored', 'name' => 'old.pdf', 'size' => 1, 'mime_type' => 'application/pdf'];

    $validator = validator(['documents' => [$stored, $upload]], ['documents' => [new Uploads(['mimes:pdf'])]]);

    expect($validator->passes())->toBeTrue();
});

test('each upload that fails the rules, was changed, or is gone fails with its name', function (Closure $spoil, string $message): void {
    $upload = $spoil(Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('uploads', UploadedFile::fake()->image('photo.png'))->get('items')[0]);

    $validator = validator(['documents' => [$upload]], ['documents' => [new Uploads(['mimes:pdf'])]]);

    expect($validator->errors()->get('documents'))->toBe([$message]);
})->with([
    'a file that fails the rules' => [fn (array $item): array => $item, 'photo.png was not added. The documents field must be a file of type: pdf.'],
    'a changed reference' => [fn (array $item): array => [...$item, 'upload' => 'livewire-file:00000000:'.str($item['upload'])->afterLast(':')], 'photo.png is no longer on the server. Upload it again.'],
    'a deleted upload' => [function (array $item): array {
        FileUploadConfiguration::storage()->deleteDirectory(FileUploadConfiguration::path('', false));

        return $item;
    }, 'photo.png is no longer on the server. Upload it again.'],
]);

test('a rejected upload names the field by the name that the validator gives it', function (string $locale, string $key, array $attributes, string $message): void {
    app()->setLocale($locale);
    $upload = Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('uploads', UploadedFile::fake()->image('photo.png'))->get('items')[0];
    $data = [];
    data_set($data, $key, [$upload]);

    $validator = validator($data, [$key => [new Uploads(['mimes:pdf'])]], [], $attributes);

    expect($validator->errors()->get($key))->toBe([$message]);
})->with([
    'a name from the attributes argument' => ['en', 'documents', ['documents' => 'supporting documents'], 'photo.png was not added. The supporting documents field must be a file of type: pdf.'],
    'a name from the attributes argument for a nested key' => ['en', 'form.documents', ['form.documents' => 'supporting documents'], 'photo.png was not added. The supporting documents field must be a file of type: pdf.'],
    'a nested key without a name' => ['en', 'form.supporting_documents', [], 'photo.png was not added. The supporting documents field must be a file of type: pdf.'],
    'a nested key with a name that has a dot' => ['ms', 'form.ic', ['form.ic' => 'salinan no. kad pengenalan'], 'photo.png tidak ditambah. Medan salinan no. kad pengenalan mesti fail jenis: pdf.'],
    'a name in Malay' => ['ms', 'documents', ['documents' => 'dokumen sokongan'], 'photo.png tidak ditambah. Medan dokumen sokongan mesti fail jenis: pdf.'],
]);

test('a nested key without a name takes the name in the language file of its last part', function (): void {
    trans()->load('*', 'validation', 'en');
    trans()->addLines(['validation.attributes.fixture_papers' => 'supporting papers'], 'en');

    $upload = Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('uploads', UploadedFile::fake()->image('photo.png'))->get('items')[0];

    $validator = validator(['form' => ['fixture_papers' => [$upload]]], ['form.fixture_papers' => [new Uploads(['mimes:pdf'])]]);

    expect($validator->errors()->get('form.fixture_papers'))->toBe(['photo.png was not added. The supporting papers field must be a file of type: pdf.']);
});

test('a rule object in the rules rejects or accepts an upload', function (string $content, array $errors): void {
    $readablePdf = new class implements ValidationRule
    {
        public function validate(string $attribute, mixed $value, Closure $fail): void
        {
            if (! str_starts_with((string) file_get_contents($value->getRealPath()), '%PDF')) {
                $fail('The :attribute field must be a PDF that can be read.');
            }
        }
    };
    $upload = Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('uploads', UploadedFile::fake()->createWithContent('report.pdf', $content))->get('items')[0];

    $validator = validator(['documents' => [$upload]], ['documents' => [new Uploads(['file', $readablePdf])]]);

    expect($validator->errors()->get('documents'))->toBe($errors);
})->with([
    'a file that the rule rejects' => ['not a pdf', ['report.pdf was not added. The documents field must be a PDF that can be read.']],
    'a file that the rule accepts' => ['%PDF-1.4 report', []],
]);

test('an item without a uuid, with a uuid that is not a string, or that is not an array fails once with the invalid message', function (mixed $item): void {
    $validator = validator(['documents' => [$item, $item]], ['documents' => [new Uploads(['mimes:pdf'])]]);

    expect($validator->errors()->get('documents'))->toBe(['The file list was changed. Reload the page and try again.']);
})->with([
    'an empty item' => [[]],
    'an array uuid' => [['uuid' => []]],
    'an empty uuid' => [['uuid' => '']],
    'an integer uuid' => [['uuid' => 1]],
    'a string item' => ['stored'],
]);

test('an item without a uuid among stored items fails once with the invalid message', function (): void {
    $stored = ['uuid' => 'stored', 'name' => 'old.pdf', 'size' => 1, 'mime_type' => 'application/pdf'];

    $validator = validator(['documents' => [[], $stored]], ['documents' => [new Uploads(['mimes:pdf'])]]);

    expect($validator->errors()->get('documents'))->toBe(['The file list was changed. Reload the page and try again.']);
});
