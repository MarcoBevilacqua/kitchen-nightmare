<?php

namespace Tests\Unit\Receipt;

use App\Receipts\Extraction\Claude\ClaudeRequestBuilder;
use App\Receipts\Extraction\Claude\PreparedFile;
use Tests\TestCase;

/**
 * Spec 002 plan 4b (R14, AC-50). Assumed API: `ClaudeRequestBuilder::build(PreparedFile): array` returns the named
 * arguments of `Anthropic\Client::messages->create(...)` (keys: model, maxTokens, messages, outputConfig, and nothing else),
 * `ClaudeRequestBuilder::schema(): array`, no constructor arguments (reads config and the instructions file).
 */
class ClaudeRequestBuilderTest extends TestCase
{
    private function jpeg(): PreparedFile
    {
        return new PreparedFile(str_repeat("\xFF\xD8binary-bytes\n\r", 200), 'image/jpeg');
    }

    private function pdf(): PreparedFile
    {
        return new PreparedFile("%PDF-1.4\n".str_repeat("line\r\n", 300), 'application/pdf');
    }

    private function instructions(): string
    {
        return (string) file_get_contents(resource_path('receipts/extraction-instructions.txt'));
    }

    /**
     * @return array<string, mixed>
     */
    private function build(PreparedFile $file): array
    {
        return (new ClaudeRequestBuilder)->build($file);
    }

    public function test_r14_request_has_only_the_file_and_fixed_instructions(): void
    {
        $file = $this->jpeg();

        $request = $this->build($file);

        $this->assertEqualsCanonicalizing(['model', 'maxTokens', 'messages', 'outputConfig'], array_keys($request));
        $this->assertCount(1, $request['messages'], 'no assistant prefill, no earlier turns');
        $this->assertSame('user', $request['messages'][0]['role']);

        $content = $request['messages'][0]['content'];
        $this->assertCount(2, $content);
        $this->assertSame('image', $content[0]['type']);
        $this->assertSame(['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode($file->contents)], $content[0]['source']);
        $this->assertSame(['type' => 'text', 'text' => $this->instructions()], $content[1]);
    }

    public function test_r14_a_pdf_is_sent_as_a_document_block(): void
    {
        $file = $this->pdf();

        $content = $this->build($file)['messages'][0]['content'];

        $this->assertSame('document', $content[0]['type']);
        $this->assertSame(['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($file->contents)], $content[0]['source']);
        $this->assertSame('text', $content[1]['type']);
    }

    public function test_r14_base64_has_no_line_breaks(): void
    {
        foreach ([$this->jpeg(), $this->pdf()] as $file) {
            $data = $this->build($file)['messages'][0]['content'][0]['source']['data'];

            $this->assertStringNotContainsString("\n", $data);
            $this->assertStringNotContainsString("\r", $data);
            $this->assertSame($file->contents, base64_decode($data, true));
        }
    }

    public function test_r14_no_thinking_no_system_no_metadata_no_prefill(): void
    {
        $request = $this->build($this->jpeg());

        foreach (['thinking', 'system', 'metadata', 'tools', 'toolChoice', 'userProfileID', 'stopSequences'] as $key) {
            $this->assertArrayNotHasKey($key, $request);
        }

        $this->assertSame(['user'], array_column($request['messages'], 'role'));
    }

    public function test_ac50_instructions_are_a_fixed_non_empty_text_without_placeholders(): void
    {
        $text = $this->instructions();

        $this->assertNotSame('', trim($text));
        $this->assertStringContainsString('receipt', strtolower($text));
        $this->assertDoesNotMatchRegularExpression('/\{\{|\{\$|%s|%d|@/', $text, 'nothing is interpolated into the instructions');
        $this->assertSame($text, $this->build($this->jpeg())['messages'][0]['content'][1]['text']);
        $this->assertSame($text, $this->build($this->pdf())['messages'][0]['content'][1]['text']);
    }

    public function test_r14_model_effort_and_max_tokens_come_from_config(): void
    {
        config([
            'receipts.claude.model' => 'claude-test-model',
            'receipts.claude.effort' => 'low',
            'receipts.claude.max_tokens' => 1234,
        ]);

        $request = $this->build($this->jpeg());

        $this->assertSame('claude-test-model', $request['model']);
        $this->assertSame(1234, $request['maxTokens']);
        $this->assertSame('low', $request['outputConfig']['effort']);
    }

    public function test_r14_structured_output_uses_the_json_schema(): void
    {
        $format = $this->build($this->jpeg())['outputConfig']['format'];

        $this->assertSame('json_schema', $format['type']);
        $this->assertSame((new ClaudeRequestBuilder)->schema(), $format['schema']);
    }

    public function test_r14_schema_has_the_plan_properties_and_enums(): void
    {
        $schema = (new ClaudeRequestBuilder)->schema();

        $this->assertSame('object', $schema['type']);
        $this->assertEqualsCanonicalizing(
            ['is_receipt', 'legible', 'store_name', 'purchase_date', 'printed_total', 'lines'],
            array_keys($schema['properties']),
        );

        $line = $schema['properties']['lines']['items'];
        $this->assertEqualsCanonicalizing(['kind', 'raw_text', 'description', 'amount', 'notation'], array_keys($line['properties']));
        $this->assertEqualsCanonicalizing(['item', 'discount', 'non_item', 'void_or_return', 'unclear'], $line['properties']['kind']['enum']);

        $notation = $line['properties']['notation'];
        $this->assertEqualsCanonicalizing(
            ['type', 'count', 'size', 'size_unit', 'unit_price', 'weight', 'weight_unit'],
            array_keys($notation['properties']),
        );
        $this->assertEqualsCanonicalizing(['none', 'pack', 'multi', 'weighed'], $notation['properties']['type']['enum']);
    }

    public function test_r14_every_object_is_closed_and_fully_required_and_no_pattern_is_used(): void
    {
        $schema = (new ClaudeRequestBuilder)->schema();

        $walk = function (mixed $node, string $path) use (&$walk): void {
            if (! is_array($node)) {
                return;
            }

            $this->assertArrayNotHasKey('pattern', $node, "{$path} uses pattern");

            if (($node['type'] ?? null) === 'object') {
                $this->assertFalse($node['additionalProperties'] ?? null, "{$path} must set additionalProperties false");
                $this->assertEqualsCanonicalizing(array_keys($node['properties']), $node['required'], "{$path} must require every property");
            }

            foreach ($node as $key => $child) {
                $walk($child, "{$path}.{$key}");
            }
        };

        $walk($schema, 'schema');
    }

    public function test_r14_nullable_values_are_expressed_with_null_in_the_type(): void
    {
        $schema = (new ClaudeRequestBuilder)->schema();
        $nullable = function (array $property): bool {
            if (is_array($property['type'] ?? null) && in_array('null', $property['type'], true)) {
                return true;
            }

            return in_array('null', array_column($property['anyOf'] ?? [], 'type'), true);
        };

        foreach (['store_name', 'purchase_date', 'printed_total'] as $name) {
            $this->assertTrue($nullable($schema['properties'][$name]), $name);
        }

        $line = $schema['properties']['lines']['items']['properties'];
        foreach (['description', 'amount'] as $name) {
            $this->assertTrue($nullable($line[$name]), $name);
        }

        $notation = $line['notation']['properties'];
        foreach (['count', 'size', 'size_unit', 'unit_price', 'weight', 'weight_unit'] as $name) {
            $this->assertTrue($nullable($notation[$name]), $name);
        }
    }
}
