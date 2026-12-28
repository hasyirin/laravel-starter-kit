<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Livewire\FileUploadPage;

beforeEach(function (): void {
    Route::livewire('/browser/file-upload', FileUploadPage::class)->middleware('web');

    $this->actingAs(User::factory()->create());
    $this->pickedFiles = sys_get_temp_dir().'/'.uniqid('file-grid-', true);
    mkdir($this->pickedFiles);
    file_put_contents("{$this->pickedFiles}/scan.pdf", '%PDF-1.4 scan');
    imagepng(imagecreatetruecolor(40, 40), "{$this->pickedFiles}/photo.png");
});

afterEach(function (): void {
    File::deleteDirectory($this->pickedFiles);
});

function fileGridScript(string $body): string
{
    $helpers = <<<'SCRIPT'
        const grid = () => document.querySelector('[data-file-grid]');
        const tiles = () => [...grid().children];
        const names = () => tiles().map((tile) => tile.querySelector('[title]')?.getAttribute('title') ?? tile.getAttribute('wire:key'));
        const items = () => wire(grid()).$get('items').map((item) => item.name);
        SCRIPT;

    return browserScript("{$helpers}\n{$body}");
}

function fileGridNames(mixed $page, int $count): mixed
{
    return $page->script(fileGridScript(<<<SCRIPT
        await until(() => tiles().length === {$count} && items().length === {$count} - 1);
        await tick();

        return [names(), items()];
        SCRIPT));
}

test('a picked file becomes a tile before the dropzone', function (): void {
    $page = visit('/browser/file-upload');

    $page->attach('[data-file-grid] input[type="file"]', "{$this->pickedFiles}/scan.pdf");

    expect(fileGridNames($page, 4))->toBe([['contract.pdf', 'letter.pdf', 'scan.pdf', 'dropzone'], ['contract.pdf', 'letter.pdf', 'scan.pdf']]);
    $page->assertNoJavaScriptErrors();
});

test('a mouse drag of a tile changes the order, and a file picked after it becomes a tile before the dropzone', function (): void {
    $page = visit('/browser/file-upload');

    $page->drag('[data-file-grid] > :nth-child(1)', '[data-file-grid] > :nth-child(2)');

    expect($page->script(fileGridScript(<<<'SCRIPT'
        await until(() => items()[0] === 'letter.pdf');
        await tick();

        return [names(), items()];
        SCRIPT)))->toBe([['letter.pdf', 'contract.pdf', 'dropzone'], ['letter.pdf', 'contract.pdf']]);

    $page->attach('[data-file-grid] input[type="file"]', "{$this->pickedFiles}/scan.pdf");

    expect(fileGridNames($page, 4))->toBe([['letter.pdf', 'contract.pdf', 'scan.pdf', 'dropzone'], ['letter.pdf', 'contract.pdf', 'scan.pdf']]);
    $page->assertNoJavaScriptErrors();
});

test('a mouse drag that starts on the image of a tile changes the order', function (): void {
    $page = visit('/browser/file-upload');

    $page->attach('[data-file-grid] input[type="file"]', "{$this->pickedFiles}/photo.png");

    expect(fileGridNames($page, 4))->toBe([['contract.pdf', 'letter.pdf', 'photo.png', 'dropzone'], ['contract.pdf', 'letter.pdf', 'photo.png']]);

    $page->drag('[data-file-grid] > :nth-child(3) img', '[data-file-grid] > :nth-child(1)');

    expect($page->script(fileGridScript(<<<'SCRIPT'
        await until(() => items()[0] === 'photo.png');
        await tick();

        return [names(), items()];
        SCRIPT)))->toBe([['photo.png', 'contract.pdf', 'letter.pdf', 'dropzone'], ['photo.png', 'contract.pdf', 'letter.pdf']]);
    $page->assertNoJavaScriptErrors();
});

test('a tile dropped on the dropzone moves to the end and the dropzone stays last, also before the server answers', function (): void {
    $page = visit('/browser/file-upload');

    $page->script(fileGridScript(<<<'SCRIPT'
        document.addEventListener('dragend', () => {
            window.fileGridNamesAtDrop = names();
        }, { capture: true, once: true });
        SCRIPT));
    $page->drag('[data-file-grid] > :nth-child(1)', '[data-file-grid] > [wire\:key="dropzone"]');

    expect($page->script(fileGridScript(<<<'SCRIPT'
        await until(() => items()[0] === 'letter.pdf');
        await tick();

        return [window.fileGridNamesAtDrop, names(), items()];
        SCRIPT)))->toBe([
        ['letter.pdf', 'contract.pdf', 'dropzone'],
        ['letter.pdf', 'contract.pdf', 'dropzone'],
        ['letter.pdf', 'contract.pdf'],
    ]);
    $page->assertNoJavaScriptErrors();
});
