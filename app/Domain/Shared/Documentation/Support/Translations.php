<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Support;

use Illuminate\Support\Collection;

final readonly class Translations
{
    public const string SECTION = 'languages';

    private const string MODULES = 'modules';

    public function __construct(private string $folder, private string $label) {}

    public function links(string $path): string
    {
        $file = $this->moduleFile($path);

        if ($file === null) {
            return '';
        }

        $versions = DocsLanguages::all()
            ->unique()
            ->filter(fn (string $language): bool => $language === $file['language'] || is_file("{$this->folder}/{$this->path($file['name'], $language)}"))
            ->values();

        if ($versions->count() < 2) {
            return '';
        }

        return $versions
            ->map(fn (string $language): string => $language === $file['language']
                ? "**{$this->languageName($language)}**"
                : "[{$this->languageName($language)}]({$this->relativeLink($file['language'], $file['name'], $language)})")
            ->implode(' | ');
    }

    /**
     * @return Collection<int, array{problem: string, drift: bool}>
     */
    public function findings(): Collection
    {
        return $this->translations()
            ->flatMap(fn (array $file): array => $this->check($file['name'], $file['language'])->all())
            ->unique('problem')
            ->values();
    }

    /**
     * @return Collection<int, array{name: string, language: string}>
     */
    private function translations(): Collection
    {
        $main = DocsLanguages::main();

        return DocsLanguages::all()
            ->unique()
            ->reject(fn (string $language): bool => $language === $main)
            ->flatMap(fn (string $language): array => collect(glob("{$this->folder}/".self::MODULES."/{$language}/*.md") ?: [])
                ->filter(fn (string $file): bool => is_file($file))
                ->map(fn (string $file): array => ['name' => basename($file, '.md'), 'language' => $language])
                ->all())
            ->sortBy(fn (array $file): string => $this->path($file['name'], $file['language']))
            ->values();
    }

    /**
     * @return Collection<int, array{problem: string, drift: bool}>
     */
    private function check(string $name, string $language): Collection
    {
        $path = $this->path($name, $language);
        $mainPath = $this->path($name, DocsLanguages::main());
        $translation = new Document((string) file_get_contents("{$this->folder}/{$path}"));
        $findings = collect($translation->markers())
            ->reject(fn (array $marker): bool => ($marker['options'][DocsLanguages::ATTRIBUTE] ?? null) === $language)
            ->map(fn (array $marker): array => $this->finding("{$this->labelled($path)}:{$marker['line']} has a generated:{$marker['name']} marker without ".DocsLanguages::ATTRIBUTE."=\"{$language}\""));

        if (! is_file("{$this->folder}/{$mainPath}")) {
            return $findings
                ->prepend($this->finding("{$this->labelled($path)} is a translation of {$this->labelled($mainPath)}, which does not exist"))
                ->merge($this->brokenLinks($translation, $path));
        }

        $main = new Document((string) file_get_contents("{$this->folder}/{$mainPath}"));

        $comparisons = collect([
            $this->difference($path, $this->outline($translation), $mainPath, $this->outline($main)),
            $this->missingLanguages($translation, $path),
            $this->missingLanguages($main, $mainPath),
        ])->filter();

        return $findings
            ->merge($comparisons)
            ->merge($this->brokenLinks($translation, $path))
            ->values();
    }

    /**
     * @return list<array{line: int, text: string}>
     */
    private function outline(Document $document): array
    {
        $sections = collect($document->markers())
            ->reject(fn (array $marker): bool => $marker['name'] === self::SECTION)
            ->map(fn (array $marker): array => [
                'line' => $marker['line'],
                'text' => collect($marker['options'])
                    ->except(DocsLanguages::ATTRIBUTE)
                    ->sortKeys()
                    ->map(fn (string $value, string $option): string => " {$option}=\"{$value}\"")
                    ->prepend("generated:{$marker['name']}")
                    ->implode(''),
            ]);
        $headings = collect($document->headings())
            ->map(fn (array $heading): array => ['line' => $heading['line'], 'text' => "a level {$heading['level']} heading"]);

        return array_values($sections->merge($headings)->sortBy('line')->all());
    }

    /**
     * @param  list<array{line: int, text: string}>  $translated
     * @param  list<array{line: int, text: string}>  $main
     * @return array{problem: string, drift: bool}|null
     */
    private function difference(string $path, array $translated, string $mainPath, array $main): ?array
    {
        $count = max(count($translated), count($main));

        for ($index = 0; $index < $count; $index++) {
            $translatedItem = $translated[$index] ?? null;
            $mainItem = $main[$index] ?? null;

            if (($translatedItem['text'] ?? null) !== ($mainItem['text'] ?? null)) {
                return $this->finding("{$this->describe($path, $translatedItem)} where {$this->describe($mainPath, $mainItem)}", drift: true);
            }
        }

        return null;
    }

    /**
     * @param  array{line: int, text: string}|null  $item
     */
    private function describe(string $path, ?array $item): string
    {
        if ($item === null) {
            return "{$this->labelled($path)} has no more headings or generated sections";
        }

        return "{$this->labelled($path)}:{$item['line']} has {$item['text']}";
    }

    /**
     * @return array{problem: string, drift: bool}|null
     */
    private function missingLanguages(Document $document, string $path): ?array
    {
        if (collect($document->markers())->contains('name', self::SECTION)) {
            return null;
        }

        return $this->finding("{$this->labelled($path)} has no generated:".self::SECTION.' section');
    }

    /**
     * @return Collection<int, array{problem: string, drift: bool}>
     */
    private function brokenLinks(Document $document, string $path): Collection
    {
        $directory = dirname("{$this->folder}/{$path}");

        return collect($document->links())
            ->reject(fn (array $link): bool => preg_match('/^(?:[a-z][a-z0-9+.-]*:|[#\/])/i', $link['target']) === 1)
            ->reject(fn (array $link): bool => file_exists("{$directory}/".str($link['target'])->before('#')))
            ->map(fn (array $link): array => $this->finding("{$this->labelled($path)}:{$link['line']} links to [{$link['target']}], which is not a file"))
            ->values();
    }

    /**
     * @return array{problem: string, drift: bool}
     */
    private function finding(string $problem, bool $drift = false): array
    {
        return ['problem' => $problem, 'drift' => $drift];
    }

    /**
     * @return array{name: string, language: string}|null
     */
    private function moduleFile(string $path): ?array
    {
        $parts = str($path)->chopEnd('.md')->explode('/');
        $languageFolder = (string) $parts->get(1);

        if (! str_ends_with($path, '.md') || $parts->first() !== self::MODULES) {
            return null;
        }

        if ($parts->count() === 2) {
            return ['name' => (string) $parts->last(), 'language' => DocsLanguages::main()];
        }

        if ($parts->count() === 3 && $languageFolder !== DocsLanguages::main() && DocsLanguages::all()->contains($languageFolder)) {
            return ['name' => (string) $parts->last(), 'language' => $languageFolder];
        }

        return null;
    }

    private function path(string $name, string $language): string
    {
        if ($language === DocsLanguages::main()) {
            return self::MODULES."/{$name}.md";
        }

        return self::MODULES."/{$language}/{$name}.md";
    }

    private function relativeLink(string $from, string $name, string $to): string
    {
        $prefix = $from === DocsLanguages::main() ? '' : '../';

        return $prefix.str($this->path($name, $to))->after(self::MODULES.'/');
    }

    private function languageName(string $language): string
    {
        $name = config("system.languages.{$language}");

        return is_string($name) ? $name : str($language)->upper()->value();
    }

    private function labelled(string $path): string
    {
        return "{$this->label}/{$path}";
    }
}
