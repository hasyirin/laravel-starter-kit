<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use App\Livewire\Components\FileUpload;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\ViewException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Enums\Folder;

test('a file that passes the rules becomes an item with a signed upload', function (): void {
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['mimes:pdf', 'max:1024']])
        ->set('uploads', UploadedFile::fake()->create('report.pdf', 120, 'application/pdf'));

    $item = $component->get('items')[0];

    expect($component->get('items'))->toHaveCount(1)
        ->and([$item['name'], $item['size'], $item['mime_type']])->toBe(['report.pdf', 120 * 1024, 'application/pdf'])
        ->and(TemporaryUploadedFile::unserializeFromLivewireRequest($item['upload']))->toBeInstanceOf(TemporaryUploadedFile::class);
    $component->assertHasNoErrors();
});

test('a file that fails the rules is left out with its name and the reason, which names the field by its label', function (string $locale, ?string $label, string $message): void {
    app()->setLocale($locale);

    $component = Livewire::test(FileUpload::class, ['fileRules' => ['mimes:pdf'], 'label' => $label])
        ->set('uploads', UploadedFile::fake()->image('photo.png'));

    expect($component->get('items'))->toBe([])
        ->and($component->errors()->first('uploads'))->toBe($message);
})->with([
    'a label' => ['en', 'Supporting document', 'photo.png was not added. The supporting document field must be a file of type: pdf.'],
    'a label with a capital after its first letter' => ['en', 'MyKad copy', 'photo.png was not added. The MyKad copy field must be a file of type: pdf.'],
    'no label' => ['en', null, 'photo.png was not added. The file field must be a file of type: pdf.'],
    'a Malay label' => ['ms', 'Dokumen sokongan', 'photo.png tidak ditambah. Medan dokumen sokongan mesti fail jenis: pdf.'],
    'no label in Malay' => ['ms', null, 'photo.png tidak ditambah. Medan fail mesti fail jenis: pdf.'],
]);

test('the browser cannot change the label', function (): void {
    expect(fn () => Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'label' => 'Documents'])->set('label', 'Other'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('a full field leaves out more files and says how many it takes', function (bool $multiple, ?int $max, string $message): void {
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => $multiple, 'max' => $max])
        ->set('items', [
            ['uuid' => 'first', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
            ['uuid' => 'second', 'name' => 'b.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
        ])
        ->set('uploads', $multiple ? [UploadedFile::fake()->create('c.pdf')] : UploadedFile::fake()->create('c.pdf'));

    expect(array_column($component->get('items'), 'uuid'))->toBe(['first', 'second'])
        ->and($component->errors()->first('uploads'))->toBe($message);
})->with([
    'one file' => [false, null, 'c.pdf was not added. You can add 1 file.'],
    'a maximum' => [true, 2, 'c.pdf was not added. You can add up to 2 files.'],
]);

test('remove takes out the item and deletes its upload', function (): void {
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true])
        ->set('uploads', [UploadedFile::fake()->create('a.pdf'), UploadedFile::fake()->create('b.pdf')]);
    [$first, $second] = $component->get('items');
    $file = TemporaryUploadedFile::unserializeFromLivewireRequest($first['upload']);

    $component->call('remove', $first['uuid']);

    expect(array_column($component->get('items'), 'name'))->toBe(['b.pdf'])
        ->and($file->exists())->toBeFalse()
        ->and(TemporaryUploadedFile::unserializeFromLivewireRequest($second['upload'])->exists())->toBeTrue();
});

test('sort moves an item to its new position', function (): void {
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true])
        ->set('items', array_map(fn (string $uuid): array => ['uuid' => $uuid, 'name' => "{$uuid}.pdf", 'size' => 1, 'mime_type' => 'application/pdf'], ['a', 'b', 'c']));

    $component->call('sort', 'c', 0);

    expect(array_column($component->get('items'), 'uuid'))->toBe(['c', 'a', 'b']);
});

test('a multiple upload lets the user drag its files unless sortable is off', function (): void {
    $items = [['uuid' => 'a', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf']];

    Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true])
        ->set('items', $items)
        ->assertSeeHtml('wire:sort="sort"')
        ->assertSeeHtml('wire:sort:item="a"');
    Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true, 'sortable' => false])
        ->set('items', $items)
        ->assertDontSeeHtml('wire:sort');
});

test('a multiple upload with sortable off does not change the order', function (): void {
    $items = array_map(fn (string $uuid): array => ['uuid' => $uuid, 'name' => "{$uuid}.pdf", 'size' => 1, 'mime_type' => 'application/pdf'], ['a', 'b', 'c']);
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true, 'sortable' => false])->set('items', $items);

    $component->call('sort', 'c', 0);

    expect($component->get('items'))->toBe($items);
});

test('a disabled field takes no uploads and keeps its items in place', function (): void {
    $items = [
        ['uuid' => 'a', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
        ['uuid' => 'b', 'name' => 'b.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ];
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true, 'disabled' => true])->set('items', $items);

    $component->set('uploads', [UploadedFile::fake()->create('c.pdf')])
        ->call('remove', 'a')
        ->call('sort', 'b', 0);

    expect($component->get('items'))->toBe($items);
    $component->assertDontSeeHtml('data-flux-file-upload-dropzone')
        ->assertDontSeeHtml('data-flux-file-item-remove');
});

test('a file upload without rules is refused', function (): void {
    expect(fn () => Livewire::test(FileUpload::class))->toThrow(ViewException::class, 'A file upload needs rules');
});

test('the dropzone accepts the file types of the rules and shows their limits', function (array $rules, ?string $accept, string $text): void {
    $document = HTMLDocument::createFromString(Livewire::test(FileUpload::class, ['fileRules' => $rules])->html(), LIBXML_NOERROR);

    expect($document->querySelector('ui-file-upload')?->getAttribute('accept'))->toBe($accept)
        ->and(preg_replace('/\s+/', ' ', trim((string) $document->querySelector('[data-flux-file-upload-dropzone]')?->textContent)))->toBe($text);
})->with([
    'types and size' => [['mimes:pdf,jpg', 'max:10240'], '.pdf,.jpg', 'Drop a file here or click to browse PDF, JPG up to 10 MB'],
    'extensions' => [['extensions:csv'], '.csv', 'Drop a file here or click to browse CSV'],
    'size only' => [['file', 'max:512'], null, 'Drop a file here or click to browse Up to 512 KB'],
    'images' => [['image'], 'image/*', 'Drop a file here or click to browse'],
    'mime types' => [['mimetypes:application/pdf'], 'application/pdf', 'Drop a file here or click to browse'],
]);

test('the heading, text, and accepted types can be set', function (): void {
    $document = HTMLDocument::createFromString(Livewire::test(FileUpload::class, ['fileRules' => ['mimes:pdf'], 'heading' => 'Add a payslip', 'text' => 'Your latest one', 'accept' => 'application/pdf'])->html(), LIBXML_NOERROR);

    expect($document->querySelector('ui-file-upload')?->getAttribute('accept'))->toBe('application/pdf')
        ->and($document->querySelector('[data-flux-file-upload-dropzone]')?->textContent)->toContain('Add a payslip')->toContain('Your latest one');
});

test('a stored image shows its preview or itself and opens in a new tab, and another stored file downloads, all through the media route', function (): void {
    $document = HTMLDocument::createFromString(Livewire::test(FileUpload::class, ['fileRules' => ['file'], 'multiple' => true])
        ->set('items', [
            ['uuid' => 'photo', 'name' => 'photo.png', 'size' => 1, 'mime_type' => 'image/png'],
            ['uuid' => 'scan', 'name' => 'scan.jpg', 'size' => 1, 'mime_type' => 'image/jpeg', 'preview' => true],
            ['uuid' => 'report', 'name' => 'report.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
        ])
        ->html(), LIBXML_NOERROR);

    $photo = $document->querySelector('[wire\:key="photo"]');
    $report = $document->querySelector('[wire\:key="report"]');

    expect($photo?->querySelector('img')?->getAttribute('src'))->toBe(route('media.show', 'photo'))
        ->and($document->querySelector('[wire\:key="scan"] img')?->getAttribute('src'))->toBe(route('media.show', ['scan', 'preview']))
        ->and($photo?->querySelector('a[aria-label="Open photo.png"]')?->getAttribute('target'))->toBe('_blank')
        ->and($report?->querySelector('img'))->toBeNull()
        ->and($report?->querySelector('a[aria-label="Download report.pdf"]')?->getAttribute('href'))->toBe(route('media.show', 'report'));
});

test('items lists the media of one collection in their order', function (): void {
    Storage::fake('media');
    $user = User::factory()->create();
    $first = $user->addMedia(UploadedFile::fake()->createWithContent('first.pdf', '%PDF-1.4 first'))->toMediaCollection('documents');
    $second = $user->addMedia(UploadedFile::fake()->createWithContent('second.txt', 'second file'))->toMediaCollection('documents');
    $user->addMedia(UploadedFile::fake()->createWithContent('avatar.txt', 'avatar'))->toMediaCollection('avatar');
    $second->update(['order_column' => 0]);

    $items = FileUpload::items($user->fresh(), Folder::Documents);

    expect($items)->toBe([
        ['uuid' => $second->uuid, 'name' => 'second.txt', 'size' => 11, 'mime_type' => 'text/plain', 'preview' => false],
        ['uuid' => $first->uuid, 'name' => 'first.pdf', 'size' => 14, 'mime_type' => 'application/pdf', 'preview' => false],
    ]);
});

test('an unset bound property counts as no items', function (): void {
    $component = Livewire::test(FileUpload::class, ['fileRules' => ['file']])->set('items');

    expect($component->get('items'))->toBe([]);
    $component->assertSeeHtml('data-flux-file-upload-dropzone');
});

function fileUploadDocument(array $params, array $items = []): HTMLDocument
{
    return HTMLDocument::createFromString(Livewire::test(FileUpload::class, $params)->set('items', $items)->html(), LIBXML_NOERROR);
}

test('a grid shows each file as a tile and the dropzone with the limits as the last tile, which the user cannot drag', function (): void {
    $document = fileUploadDocument(['fileRules' => ['mimes:pdf', 'max:1024'], 'multiple' => true, 'grid' => true], [
        ['uuid' => 'a', 'name' => 'a.pdf', 'size' => 2048, 'mime_type' => 'application/pdf'],
        ['uuid' => 'b', 'name' => 'b.pdf', 'size' => 2048, 'mime_type' => 'application/pdf'],
    ]);

    $grid = $document->querySelector('[data-file-grid]');
    $tiles = [...$grid?->children ?? []];
    $dropzone = $grid?->lastElementChild;

    expect(array_map(fn (Element $tile): ?string => $tile->getAttribute('wire:key'), $tiles))->toBe(['a', 'b', 'dropzone'])
        ->and($tiles[0]->getAttribute('wire:sort:item'))->toBe('a')
        ->and($grid?->getAttribute('wire:sort'))->toBe('sort')
        ->and($grid?->getAttribute('wire:sort:config'))->toContain('delayOnTouchOnly: true')
        ->and($dropzone?->hasAttribute('wire:sort:ignore'))->toBeTrue()
        ->and($dropzone?->hasAttribute('wire:sort:item'))->toBeFalse()
        ->and($dropzone?->querySelector('[data-flux-file-upload-dropzone]')?->getAttribute('aria-label'))->toBe('Add files PDF up to 1 MB')
        ->and(preg_replace('/\s+/', ' ', trim((string) $dropzone?->querySelector('[data-flux-file-upload-dropzone]')?->textContent)))->toBe('Add files PDF up to 1 MB')
        ->and($tiles[0]->querySelector('[title="a.pdf"]')?->textContent)->toBe('a.pdf')
        ->and($grid?->nextElementSibling?->hasAttribute('data-flux-error'))->toBeTrue();
});

test('a grid tile shows the same image as the row for a stored image, and an icon for a file without a preview', function (): void {
    $items = [
        ['uuid' => 'photo', 'name' => 'photo.png', 'size' => 1, 'mime_type' => 'image/png'],
        ['uuid' => 'scan', 'name' => 'scan.jpg', 'size' => 1, 'mime_type' => 'image/jpeg', 'preview' => true],
        ['uuid' => 'report', 'name' => 'report.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ];
    $rows = fileUploadDocument(['fileRules' => ['file'], 'multiple' => true], $items);
    $grid = fileUploadDocument(['fileRules' => ['file'], 'multiple' => true, 'grid' => true], $items);

    foreach (['photo', 'scan'] as $uuid) {
        expect($grid->querySelector("[data-file-grid] [wire\\:key=\"{$uuid}\"] img")?->getAttribute('src'))
            ->toBe($rows->querySelector("[wire\\:key=\"{$uuid}\"] img")?->getAttribute('src'));
    }

    expect($grid->querySelector('[wire\:key="report"] img'))->toBeNull()
        ->and($grid->querySelector('[wire\:key="report"] [data-flux-icon]'))->not->toBeNull();
});

test('a grid tile labels its buttons as the row does', function (bool $disabled): void {
    $items = [
        ['uuid' => 'photo', 'name' => 'photo.png', 'size' => 1, 'mime_type' => 'image/png'],
        ['uuid' => 'report', 'name' => 'report.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ];
    $labels = fn (HTMLDocument $document): array => array_map(
        fn (Element $button): ?string => $button->getAttribute('aria-label'),
        [...$document->querySelectorAll('[wire\:key="photo"] [aria-label], [wire\:key="report"] [aria-label]')],
    );

    $rowLabels = $labels(fileUploadDocument(['fileRules' => ['file'], 'multiple' => true, 'disabled' => $disabled], $items));

    expect($labels(fileUploadDocument(['fileRules' => ['file'], 'multiple' => true, 'disabled' => $disabled, 'grid' => true], $items)))
        ->toBe($rowLabels)
        ->not->toBeEmpty();
})->with(['enabled' => [false], 'disabled' => [true]]);

test('a grid has no dropzone and no limits when it is full or disabled', function (array $params): void {
    $document = fileUploadDocument(['fileRules' => ['mimes:pdf', 'max:1024'], 'multiple' => true, 'grid' => true, ...$params], [
        ['uuid' => 'a', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ]);

    expect($document->querySelector('[data-file-grid] [wire\:key="a"]'))->not->toBeNull()
        ->and($document->querySelector('[wire\:key="dropzone"]'))->toBeNull()
        ->and($document->querySelector('[data-flux-file-upload-dropzone]'))->toBeNull()
        ->and($document->body?->textContent)->not->toContain('PDF up to 1 MB');
})->with([
    'full' => [['max' => 1]],
    'disabled' => [['disabled' => true]],
]);

test('a disabled grid without files says so and shows no grid', function (): void {
    $document = fileUploadDocument(['fileRules' => ['file'], 'multiple' => true, 'grid' => true, 'disabled' => true]);

    expect($document->querySelector('[data-file-grid]'))->toBeNull()
        ->and($document->body?->textContent)->toContain('No files.');
});

test('a grid without multiple shows one tile that the user cannot drag', function (): void {
    $document = fileUploadDocument(['fileRules' => ['mimes:pdf'], 'grid' => true], [
        ['uuid' => 'a', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ]);

    $grid = $document->querySelector('[data-file-grid]');

    expect(array_map(fn (Element $tile): ?string => $tile->getAttribute('wire:key'), [...$grid?->children ?? []]))->toBe(['a'])
        ->and($document->querySelector('[wire\:sort], [wire\:sort\:item], [wire\:sort\:config]'))->toBeNull();

    $empty = fileUploadDocument(['fileRules' => ['mimes:pdf'], 'grid' => true]);

    expect(preg_replace('/\s+/', ' ', trim((string) $empty->querySelector('[data-file-grid] [data-flux-file-upload-dropzone]')?->textContent)))->toBe('Add a file PDF');
});

test('a grid ignores inline', function (): void {
    $inline = fileUploadDocument(['fileRules' => ['file'], 'grid' => true, 'inline' => true]);
    $block = fileUploadDocument(['fileRules' => ['file'], 'grid' => true]);

    expect($inline->querySelector('[data-flux-file-upload-dropzone]')?->getAttribute('class'))
        ->toBe($block->querySelector('[data-flux-file-upload-dropzone]')?->getAttribute('class'))
        ->not->toBeNull();
});

test('a file upload shows its files as rows unless grid is on', function (): void {
    $document = fileUploadDocument(['fileRules' => ['file'], 'multiple' => true], [
        ['uuid' => 'a', 'name' => 'a.pdf', 'size' => 1, 'mime_type' => 'application/pdf'],
    ]);

    expect($document->querySelector('[data-file-grid]'))->toBeNull()
        ->and($document->querySelector('[wire\:key="a"] [data-flux-file-item]'))->not->toBeNull();
});

test('a grid dropzone shows the heading and text that are set', function (): void {
    $document = fileUploadDocument(['fileRules' => ['mimes:pdf'], 'grid' => true, 'heading' => 'Add a payslip', 'text' => 'Your latest one']);

    expect(preg_replace('/\s+/', ' ', trim((string) $document->querySelector('[data-file-grid] [data-flux-file-upload-dropzone]')?->textContent)))->toBe('Add a payslip Your latest one');
});

test('a grid tile shows the size as the row does', function (int $size): void {
    $items = [['uuid' => 'a', 'name' => 'a.pdf', 'size' => $size, 'mime_type' => 'application/pdf']];
    $rowSize = fileUploadDocument(['fileRules' => ['file']], $items)->querySelector('[wire\:key="a"] [data-slot="content"] > div:last-child')?->textContent;

    expect(fileUploadDocument(['fileRules' => ['file'], 'grid' => true], $items)->querySelector('[data-file-grid] [wire\:key="a"] [title] + div')?->textContent)
        ->toBe($rowSize)
        ->not->toBeEmpty();
})->with([
    'bytes' => [1000],
    'kilobytes' => [1536],
    'almost a megabyte' => [1000000],
    'megabytes' => [5 * 1024 * 1024],
    'gigabytes' => [3 * 1024 * 1024 * 1024],
]);

test('a grid dropzone shows no upload progress, and the row dropzone does', function (): void {
    $progress = '[data-flux-file-upload-dropzone] [style*="--flux-file-upload-progress"]';

    expect(fileUploadDocument(['fileRules' => ['mimes:pdf']])->querySelector($progress))->not->toBeNull()
        ->and(fileUploadDocument(['fileRules' => ['mimes:pdf'], 'grid' => true])->querySelector($progress))->toBeNull();
});
