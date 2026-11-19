<?php

namespace App\Support;

final class SafeCmsText
{
    /**
     * Parse plain structured text (## headings, ### subheadings, - bullet items, paragraphs)
     * into safe renderable blocks without allowing raw HTML injection.
     *
     * @return list<array{type: 'h2'|'h3'|'ul'|'p', text?: string, items?: list<string>}>
     */
    public static function parseBlocks(string $rawContent): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($rawContent));
        if ($normalized === '') {
            return [];
        }

        $lines = explode("\n", $normalized);
        $blocks = [];
        $paragraphLines = [];
        $listItems = [];

        $flushParagraph = static function () use (&$blocks, &$paragraphLines): void {
            if ($paragraphLines === []) {
                return;
            }

            $blocks[] = [
                'type' => 'p',
                'text' => implode(' ', $paragraphLines),
            ];
            $paragraphLines = [];
        };

        $flushList = static function () use (&$blocks, &$listItems): void {
            if ($listItems === []) {
                return;
            }

            $blocks[] = [
                'type' => 'ul',
                'items' => $listItems,
            ];
            $listItems = [];
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);

            if ($line === '') {
                $flushParagraph();
                $flushList();

                continue;
            }

            if (str_starts_with($line, '### ')) {
                $flushParagraph();
                $flushList();
                $text = trim(substr($line, 4));
                if ($text !== '') {
                    $blocks[] = ['type' => 'h3', 'text' => $text];
                }

                continue;
            }

            if (str_starts_with($line, '## ')) {
                $flushParagraph();
                $flushList();
                $text = trim(substr($line, 3));
                if ($text !== '') {
                    $blocks[] = ['type' => 'h2', 'text' => $text];
                }

                continue;
            }

            if (str_starts_with($line, '- ') || str_starts_with($line, '* ')) {
                $flushParagraph();
                $item = trim(substr($line, 2));
                if ($item !== '') {
                    $listItems[] = $item;
                }

                continue;
            }

            $flushList();
            $paragraphLines[] = $line;
        }

        $flushParagraph();
        $flushList();

        return $blocks;
    }
}
