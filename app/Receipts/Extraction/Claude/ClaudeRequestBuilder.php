<?php

namespace App\Receipts\Extraction\Claude;

/**
 * Builds the arguments of `Anthropic\Client::messages->create()`: the file and the fixed instructions only (R14, AC-50).
 */
class ClaudeRequestBuilder
{
    /**
     * @return array{model: string, maxTokens: int, messages: list<array<string, mixed>>, outputConfig: array<string, mixed>}
     */
    public function build(PreparedFile $file): array
    {
        $data = base64_encode($file->contents);

        $fileBlock = $file->mimeType === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $file->mimeType, 'data' => $data]];

        return [
            'model' => (string) config('receipts.claude.model'),
            'maxTokens' => (int) config('receipts.claude.max_tokens'),
            'messages' => [[
                'role' => 'user',
                'content' => [
                    $fileBlock,
                    ['type' => 'text', 'text' => $this->instructions()],
                ],
            ]],
            'outputConfig' => [
                'effort' => (string) config('receipts.claude.effort'),
                'format' => ['type' => 'json_schema', 'schema' => $this->schema()],
            ],
        ];
    }

    /**
     * The JSON Schema of the answer. Closed objects, every property required, nullable values as `anyOf` with null,
     * no `pattern` (formats are checked in PHP).
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $nullable = fn (array $schema): array => ['anyOf' => [$schema, ['type' => 'null']]];
        $text = ['type' => 'string'];

        return $this->object([
            'is_receipt' => ['type' => 'boolean'],
            'legible' => ['type' => 'boolean'],
            'store_name' => $nullable($text),
            'purchase_date' => $nullable($text),
            'printed_total' => $nullable($text),
            'lines' => [
                'type' => 'array',
                'items' => $this->object([
                    'kind' => ['type' => 'string', 'enum' => ['item', 'discount', 'non_item', 'void_or_return', 'unclear']],
                    'raw_text' => $text,
                    'description' => $nullable($text),
                    'amount' => $nullable($text),
                    'notation' => $this->object([
                        'type' => ['type' => 'string', 'enum' => ['none', 'pack', 'multi', 'weighed']],
                        'count' => $nullable(['type' => 'integer']),
                        'size' => $nullable($text),
                        'size_unit' => $nullable(['type' => 'string', 'enum' => ['g', 'hg', 'kg', 'ml', 'cl', 'l']]),
                        'unit_price' => $nullable($text),
                        'weight' => $nullable($text),
                        'weight_unit' => $nullable(['type' => 'string', 'enum' => ['kg', 'g']]),
                    ]),
                ]),
            ],
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    private function instructions(): string
    {
        return (string) file_get_contents(resource_path('receipts/extraction-instructions.txt'));
    }
}
