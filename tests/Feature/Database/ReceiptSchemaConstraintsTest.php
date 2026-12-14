<?php

namespace Tests\Feature\Database;

use App\Models\CatalogProduct;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 002 plan section 2 and 11 (B1, B2, B3, S1, S2, S4 to S6, N3, N4): named CHECKs, keys, generated column and FK
 * behaviour of receipts, receipt_lines, receipt_description_links and the consent columns of users.
 * Each test provokes at most one violation (it aborts the surrounding transaction).
 */
class ReceiptSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    private function ulid(): string
    {
        return Str::lower((string) Str::ulid());
    }

    private function assertViolates(string $constraint, callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }

        $this->fail("Expected the statement to violate {$constraint}.");
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receiptRow(int $userId, array $overrides = []): array
    {
        return array_merge([
            'public_id' => $this->ulid(),
            'user_id' => $userId,
            'status' => 'processing',
            'file_path' => 'users/1/receipts/x.jpg',
            'file_mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function lineRow(int $receiptId, array $overrides = []): array
    {
        return array_merge([
            'public_id' => $this->ulid(),
            'receipt_id' => $receiptId,
            'position' => 1,
            'kind' => 'item',
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function linkRow(int $userId, int $productId, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $userId,
            'description_key' => 'latte intero',
            'description' => 'Latte intero',
            'catalog_product_id' => $productId,
            'created_at' => '2026-12-12 10:00:00+00',
            'updated_at' => '2026-12-12 10:00:00+00',
        ], $overrides);
    }

    private function newReceiptId(?int $userId = null, array $overrides = []): int
    {
        $userId ??= User::factory()->create()->id;

        return DB::table('receipts')->insertGetId($this->receiptRow($userId, $overrides));
    }

    // ---- receipts ----

    public function test_r2_a_valid_receipt_row_is_accepted_with_defaults(): void
    {
        $userId = User::factory()->create()->id;
        $id = DB::table('receipts')->insertGetId($this->receiptRow($userId, ['file_size' => 5242880, 'purchase_date' => '2000-01-01']));

        $row = DB::table('receipts')->where('id', $id)->first();
        $this->assertSame('processing', $row->status);
        $this->assertNull($row->file_deleted_at);
        $this->assertNull($row->failure_reason);
    }

    public function test_s5_file_deleted_at_exists_and_has_no_check_in_the_mvp(): void
    {
        $userId = User::factory()->create()->id;

        DB::table('receipts')->insert($this->receiptRow($userId, ['file_path' => null, 'file_deleted_at' => null]));

        $this->assertSame(1, DB::table('receipts')->count());
    }

    public function test_r2_receipts_public_id_is_unique(): void
    {
        $userId = User::factory()->create()->id;
        $publicId = $this->ulid();
        DB::table('receipts')->insert($this->receiptRow($userId, ['public_id' => $publicId]));

        $this->assertViolates('receipts_public_id_unique', fn () => DB::table('receipts')->insert($this->receiptRow($userId, ['public_id' => $publicId])));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function badReceiptRows(): array
    {
        return [
            'public id too short' => ['receipts_public_id_check', ['public_id' => '01jfa']],
            'public id uppercase' => ['receipts_public_id_check', ['public_id' => '01JFA0000000000000000000AA']],
            'status unknown' => ['receipts_status_check', ['status' => 'done']],
            'failed without reason' => ['receipts_failure_check', ['status' => 'failed', 'failure_reason' => null]],
            'reason without failed' => ['receipts_failure_check', ['status' => 'to_review', 'failure_reason' => 'unreadable']],
            'unknown reason' => ['receipts_failure_check', ['status' => 'failed', 'failure_reason' => 'boom']],
            'store name empty' => ['receipts_store_name_check', ['store_name' => '']],
            'store name leading space' => ['receipts_store_name_check', ['store_name' => ' Coop']],
            'store name trailing space' => ['receipts_store_name_check', ['store_name' => 'Coop ']],
            'store name 201 chars' => ['receipts_store_name_check', ['store_name' => 'x201']],
            'purchase date before 2000' => ['receipts_purchase_date_check', ['purchase_date' => '1999-12-31']],
            'printed total negative' => ['receipts_printed_total_check', ['printed_total' => '-0.01']],
            'printed total 100000' => ['receipts_printed_total_check', ['printed_total' => '100000']],
            'file path empty' => ['receipts_file_path_check', ['file_path' => '']],
            'mime gif' => ['receipts_file_mime_type_check', ['file_mime_type' => 'image/gif']],
            'mime heic sequence' => ['receipts_file_mime_type_check', ['file_mime_type' => 'image/heic-sequence']],
            'file size 0' => ['receipts_file_size_check', ['file_size' => 0]],
            'file size 5242881' => ['receipts_file_size_check', ['file_size' => 5242881]],
            'confirmed without confirmed_at' => ['receipts_confirmed_check', ['status' => 'confirmed', 'confirmed_at' => null]],
            'confirmed_at without confirmed' => ['receipts_confirmed_check', ['status' => 'to_review', 'confirmed_at' => '2026-12-12 10:00:00+00']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('badReceiptRows')]
    public function test_r2_receipts_checks_reject_a_bad_row(string $constraint, array $overrides): void
    {
        if (($overrides['store_name'] ?? null) === 'x201') {
            $overrides['store_name'] = str_repeat('x', 201);
        }
        $userId = User::factory()->create()->id;

        $this->assertViolates($constraint, fn () => DB::table('receipts')->insert($this->receiptRow($userId, $overrides)));
    }

    public function test_r2_failed_and_confirmed_rows_with_their_dependent_columns_are_accepted(): void
    {
        $userId = User::factory()->create()->id;

        DB::table('receipts')->insert($this->receiptRow($userId, ['status' => 'failed', 'failure_reason' => 'unreadable']));
        DB::table('receipts')->insert($this->receiptRow($userId, ['status' => 'confirmed', 'confirmed_at' => '2026-12-12 10:00:00+00']));

        $this->assertSame(2, DB::table('receipts')->count());
    }

    public function test_r2_receipts_user_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'receipts')->where('indexname', 'receipts_user_id_index')->exists(),
        );
    }

    // ---- receipt_lines ----

    public function test_r2_a_valid_item_line_row_is_accepted_with_defaults(): void
    {
        $receiptId = $this->newReceiptId();

        $id = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId));

        $row = DB::table('receipt_lines')->where('id', $id)->first();
        $this->assertSame('', $row->raw_text);
        $this->assertSame('', $row->description);
        $this->assertSame('unknown', $row->quantity_source);
        $this->assertFalse($row->is_void_or_return);
        $this->assertSame('0.00', $row->discount);
        $this->assertNull($row->net_price);
    }

    public function test_r2_receipt_lines_public_id_is_unique(): void
    {
        $receiptId = $this->newReceiptId();
        $publicId = $this->ulid();
        DB::table('receipt_lines')->insert($this->lineRow($receiptId, ['public_id' => $publicId]));

        $this->assertViolates('receipt_lines_public_id_unique', fn () => DB::table('receipt_lines')->insert(
            $this->lineRow($receiptId, ['public_id' => $publicId, 'position' => 2]),
        ));
    }

    public function test_r2_receipt_lines_public_id_check_rejects_a_bad_ulid(): void
    {
        $receiptId = $this->newReceiptId();

        $this->assertViolates('receipt_lines_public_id_check', fn () => DB::table('receipt_lines')->insert(
            $this->lineRow($receiptId, ['public_id' => '01JFA0000000000000000000AA']),
        ));
    }

    public function test_s2_receipt_and_position_are_unique_together(): void
    {
        $receiptId = $this->newReceiptId();
        DB::table('receipt_lines')->insert($this->lineRow($receiptId));

        $this->assertViolates('receipt_lines_receipt_id_position_unique', fn () => DB::table('receipt_lines')->insert($this->lineRow($receiptId)));
    }

    public function test_s2_two_receipts_may_use_the_same_position_and_gaps_are_allowed(): void
    {
        $first = $this->newReceiptId();
        $second = $this->newReceiptId();

        DB::table('receipt_lines')->insert($this->lineRow($first, ['position' => 1]));
        DB::table('receipt_lines')->insert($this->lineRow($first, ['position' => 7]));
        DB::table('receipt_lines')->insert($this->lineRow($second, ['position' => 1]));

        $this->assertSame(3, DB::table('receipt_lines')->count());
    }

    public function test_s2_position_key_is_deferrable_initially_immediate(): void
    {
        $constraint = DB::table('pg_constraint')->where('conname', 'receipt_lines_receipt_id_position_unique')->first();

        $this->assertNotNull($constraint);
        $this->assertTrue($constraint->condeferrable);
        $this->assertFalse($constraint->condeferred);
    }

    public function test_s2_positions_cannot_be_swapped_without_deferring(): void
    {
        $receiptId = $this->newReceiptId();
        $a = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 1]));
        DB::table('receipt_lines')->insert($this->lineRow($receiptId, ['position' => 2]));

        $this->assertViolates('receipt_lines_receipt_id_position_unique', fn () => DB::table('receipt_lines')->where('id', $a)->update(['position' => 2]));
    }

    public function test_s2_positions_can_be_swapped_in_one_transaction_with_deferred_constraints(): void
    {
        $receiptId = $this->newReceiptId();
        $a = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 1]));
        $b = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 2]));

        DB::transaction(function () use ($a, $b): void {
            DB::statement('SET CONSTRAINTS receipt_lines_receipt_id_position_unique DEFERRED');
            DB::table('receipt_lines')->where('id', $a)->update(['position' => 2]);
            DB::table('receipt_lines')->where('id', $b)->update(['position' => 1]);
        });

        $this->assertSame(2, DB::table('receipt_lines')->where('id', $a)->value('position'));
        $this->assertSame(1, DB::table('receipt_lines')->where('id', $b)->value('position'));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function badLineRows(): array
    {
        return [
            'position 0' => ['receipt_lines_position_check', ['position' => 0]],
            'kind unknown' => ['receipt_lines_kind_check', ['kind' => 'discount']],
            'void on an item' => ['receipt_lines_void_check', ['kind' => 'item', 'is_void_or_return' => true]],
            'raw text 501 chars' => ['receipt_lines_raw_text_check', ['raw_text' => 'r501']],
            'description 201 chars' => ['receipt_lines_description_check', ['description' => 'd201']],
            'quantity negative' => ['receipt_lines_quantity_check', ['quantity' => '-1', 'unit' => 'kg', 'quantity_source' => 'explicit']],
            'quantity 1000000' => ['receipt_lines_quantity_check', ['quantity' => '1000000', 'unit' => 'kg', 'quantity_source' => 'explicit']],
            'unit unknown' => ['receipt_lines_unit_check', ['quantity' => '1', 'unit' => 'g', 'quantity_source' => 'explicit']],
            'quantity without unit' => ['receipt_lines_quantity_unit_check', ['quantity' => '1', 'unit' => null, 'quantity_source' => 'explicit']],
            'unit without quantity' => ['receipt_lines_quantity_unit_check', ['quantity' => null, 'unit' => 'kg']],
            'source unknown value' => ['receipt_lines_quantity_source_check', ['quantity_source' => 'guessed']],
            'source unknown with a quantity' => ['receipt_lines_quantity_source_check', ['quantity' => '1', 'unit' => 'kg', 'quantity_source' => 'unknown']],
            'source explicit without a quantity' => ['receipt_lines_quantity_source_check', ['quantity_source' => 'explicit']],
            'pack_count 1001' => ['receipt_lines_pack_check', ['pack_count' => 1001, 'pack_size' => '660', 'pack_size_unit' => 'ml', 'quantity' => '1', 'unit' => 'l', 'quantity_source' => 'explicit']],
            'pack_count 0' => ['receipt_lines_pack_check', ['pack_count' => 0, 'pack_size' => '660', 'pack_size_unit' => 'ml']],
            'pack_count without size' => ['receipt_lines_pack_check', ['pack_count' => 4, 'pack_size' => null, 'pack_size_unit' => null]],
            'pack_size without count' => ['receipt_lines_pack_check', ['pack_count' => null, 'pack_size' => '660', 'pack_size_unit' => 'ml']],
            'pack_size 0' => ['receipt_lines_pack_check', ['pack_count' => 4, 'pack_size' => '0', 'pack_size_unit' => 'ml']],
            'pack size without unit' => ['receipt_lines_pack_check', ['pack_count' => 4, 'pack_size' => '660', 'pack_size_unit' => null]],
            'pack size unit unknown' => ['receipt_lines_pack_size_unit_check', ['pack_count' => 4, 'pack_size' => '660', 'pack_size_unit' => 'oz']],
            'unit price negative' => ['receipt_lines_unit_price_check', ['unit_price' => '-0.0001']],
            'unit price 100000' => ['receipt_lines_unit_price_check', ['unit_price' => '100000']],
            'line price negative' => ['receipt_lines_line_price_check', ['line_price' => '-0.01']],
            'line price 100000' => ['receipt_lines_line_price_check', ['line_price' => '100000']],
            'discount negative' => ['receipt_lines_discount_check', ['discount' => '-0.01']],
            'discount 100000' => ['receipt_lines_discount_check', ['discount' => '100000']],
            'unrecognised with a product (N3)' => ['receipt_lines_unrecognised_check', ['kind' => 'unrecognised', 'catalog_product_id' => 'PRODUCT']],
            'unrecognised with a quantity (N3)' => ['receipt_lines_unrecognised_check', ['kind' => 'unrecognised', 'quantity' => '1', 'unit' => 'kg', 'quantity_source' => 'explicit']],
            'unrecognised with a pack (N3)' => ['receipt_lines_unrecognised_check', ['kind' => 'unrecognised', 'pack_count' => 4, 'pack_size' => '660', 'pack_size_unit' => 'ml']],
            'unrecognised with a unit price (N3)' => ['receipt_lines_unrecognised_check', ['kind' => 'unrecognised', 'unit_price' => '1.2000']],
            'unrecognised with a discount (N3)' => ['receipt_lines_unrecognised_check', ['kind' => 'unrecognised', 'discount' => '0.50']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('badLineRows')]
    public function test_r2_receipt_lines_checks_reject_a_bad_row(string $constraint, array $overrides): void
    {
        foreach (['raw_text' => 501, 'description' => 201] as $column => $length) {
            if (isset($overrides[$column])) {
                $overrides[$column] = str_repeat('x', $length);
            }
        }
        if (($overrides['catalog_product_id'] ?? null) === 'PRODUCT') {
            $overrides['catalog_product_id'] = CatalogProduct::factory()->create()->id;
        }
        $receiptId = $this->newReceiptId();

        $this->assertViolates($constraint, fn () => DB::table('receipt_lines')->insert($this->lineRow($receiptId, $overrides)));
    }

    public function test_b2_bounds_exactly_at_the_limit_are_accepted(): void
    {
        $receiptId = $this->newReceiptId();

        DB::table('receipt_lines')->insert($this->lineRow($receiptId, [
            'raw_text' => str_repeat('x', 500),
            'description' => str_repeat('y', 200),
            'pack_count' => 1000,
            'pack_size' => '660',
            'pack_size_unit' => 'ml',
            'quantity' => '999999.999',
            'unit' => 'l',
            'quantity_source' => 'explicit',
            'unit_price' => '99999.9999',
            'line_price' => '99999.99',
            'discount' => '99999.99',
        ]));

        $this->assertSame(1, DB::table('receipt_lines')->count());
    }

    public function test_n3_an_unrecognised_line_keeps_raw_text_description_and_the_amount_read(): void
    {
        $receiptId = $this->newReceiptId();

        DB::table('receipt_lines')->insert($this->lineRow($receiptId, [
            'kind' => 'unrecognised',
            'is_void_or_return' => true,
            'raw_text' => 'STORNO LATTE 1,20',
            'description' => 'Latte',
            'line_price' => '1.20',
        ]));

        $this->assertDatabaseHas('receipt_lines', ['kind' => 'unrecognised', 'line_price' => '1.20', 'is_void_or_return' => true]);
    }

    public function test_r5_net_price_is_generated_and_null_without_price(): void
    {
        $receiptId = $this->newReceiptId();
        $priced = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 1, 'line_price' => '10.00', 'discount' => '3.50']));
        $overDiscounted = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 2, 'line_price' => '2.00', 'discount' => '5.00']));
        $noPrice = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 3, 'line_price' => null, 'discount' => '1.00']));
        $noPriceNoDiscount = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['position' => 4, 'line_price' => null]));

        $net = fn (int $id): ?string => DB::table('receipt_lines')->where('id', $id)->value('net_price');

        $this->assertSame('6.50', $net($priced));
        $this->assertSame('0.00', $net($overDiscounted));
        $this->assertNull($net($noPrice), 'B1: a missing price is NULL, never 0');
        $this->assertNull($net($noPriceNoDiscount));
    }

    public function test_r5_net_price_follows_updates_to_price_and_discount(): void
    {
        $receiptId = $this->newReceiptId();
        $id = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, ['line_price' => '4.00']));

        DB::table('receipt_lines')->where('id', $id)->update(['discount' => '1.25']);
        $this->assertSame('2.75', DB::table('receipt_lines')->where('id', $id)->value('net_price'));

        DB::table('receipt_lines')->where('id', $id)->update(['line_price' => null]);
        $this->assertNull(DB::table('receipt_lines')->where('id', $id)->value('net_price'));
    }

    public function test_b1_net_price_column_is_stored_not_virtual(): void
    {
        $generated = DB::selectOne(
            "SELECT attgenerated FROM pg_attribute WHERE attrelid = 'receipt_lines'::regclass AND attname = 'net_price'",
        );

        $this->assertNotNull($generated);
        $this->assertSame('s', $generated->attgenerated);
    }

    public function test_r2_receipt_lines_catalog_product_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'receipt_lines')->where('indexname', 'receipt_lines_catalog_product_id_index')->exists(),
        );
    }

    // ---- receipt_description_links ----

    public function test_r13_a_valid_link_row_is_accepted(): void
    {
        $userId = User::factory()->create()->id;
        $productId = CatalogProduct::factory()->create()->id;

        DB::table('receipt_description_links')->insert($this->linkRow($userId, $productId, [
            'description_key' => str_repeat('a', 500),
            'description' => str_repeat('A', 200),
        ]));

        $this->assertSame(1, DB::table('receipt_description_links')->count());
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function badLinkRows(): array
    {
        return [
            'key empty' => ['receipt_description_links_description_key_check', ['description_key' => '']],
            'key leading space' => ['receipt_description_links_description_key_check', ['description_key' => ' latte']],
            'key trailing space' => ['receipt_description_links_description_key_check', ['description_key' => 'latte ']],
            'description empty' => ['receipt_description_links_description_check', ['description' => '']],
            'description leading space' => ['receipt_description_links_description_check', ['description' => ' Latte']],
            'description trailing space' => ['receipt_description_links_description_check', ['description' => 'Latte ']],
            'description 201 chars' => ['receipt_description_links_description_check', ['description' => 'd201']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('badLinkRows')]
    public function test_r13_receipt_description_links_checks_reject_a_bad_row(string $constraint, array $overrides): void
    {
        if (($overrides['description'] ?? null) === 'd201') {
            $overrides['description'] = str_repeat('x', 201);
        }
        $userId = User::factory()->create()->id;
        $productId = CatalogProduct::factory()->create()->id;

        $this->assertViolates($constraint, fn () => DB::table('receipt_description_links')->insert($this->linkRow($userId, $productId, $overrides)));
    }

    public function test_s1_description_key_is_unique_per_user(): void
    {
        $userId = User::factory()->create()->id;
        $productId = CatalogProduct::factory()->create()->id;
        $otherProductId = CatalogProduct::factory()->create()->id;
        DB::table('receipt_description_links')->insert($this->linkRow($userId, $productId));

        $this->assertViolates('receipt_description_links_user_id_description_key_unique', fn () => DB::table('receipt_description_links')->insert(
            $this->linkRow($userId, $otherProductId),
        ));
    }

    public function test_s1_two_users_may_remember_the_same_description_key(): void
    {
        $productId = CatalogProduct::factory()->create()->id;

        DB::table('receipt_description_links')->insert($this->linkRow(User::factory()->create()->id, $productId));
        DB::table('receipt_description_links')->insert($this->linkRow(User::factory()->create()->id, $productId));

        $this->assertSame(2, DB::table('receipt_description_links')->count());
    }

    public function test_r13_receipt_description_links_catalog_product_id_is_indexed(): void
    {
        $this->assertTrue(
            DB::table('pg_indexes')->where('tablename', 'receipt_description_links')->where('indexname', 'receipt_description_links_catalog_product_id_index')->exists(),
        );
    }

    // ---- users consent columns ----

    public function test_ac50_consent_columns_are_nullable_and_default_to_null(): void
    {
        $user = User::factory()->create();

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertNull($row->receipt_consent_provider);
        $this->assertNull($row->receipt_consent_at);
    }

    public function test_ac50_consent_provider_and_time_are_set_together(): void
    {
        $user = User::factory()->create();

        DB::table('users')->where('id', $user->id)->update(['receipt_consent_provider' => 'anthropic', 'receipt_consent_at' => '2026-12-12 10:00:00+00']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'receipt_consent_provider' => 'anthropic']);
    }

    public function test_ac50_users_receipt_consent_check_rejects_provider_without_time(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('users_receipt_consent_check', fn () => DB::table('users')->where('id', $user->id)->update(['receipt_consent_provider' => 'anthropic']));
    }

    public function test_ac50_users_receipt_consent_check_rejects_time_without_provider(): void
    {
        $user = User::factory()->create();

        $this->assertViolates('users_receipt_consent_check', fn () => DB::table('users')->where('id', $user->id)->update(['receipt_consent_at' => '2026-12-12 10:00:00+00']));
    }

    // ---- foreign keys ----

    public function test_r2_deleting_a_catalog_product_nulls_the_line_link_and_keeps_the_line(): void
    {
        $product = CatalogProduct::factory()->create();
        $receiptId = $this->newReceiptId();
        $lineId = DB::table('receipt_lines')->insertGetId($this->lineRow($receiptId, [
            'catalog_product_id' => $product->id,
            'quantity' => '1.500',
            'unit' => 'kg',
            'quantity_source' => 'estimated',
        ]));

        DB::table('catalog_products')->where('id', $product->id)->delete();

        $line = DB::table('receipt_lines')->where('id', $lineId)->first();
        $this->assertNotNull($line, 'nullOnDelete: the line survives');
        $this->assertNull($line->catalog_product_id);
        $this->assertSame('estimated', $line->quantity_source, 'no CHECK ties estimated to a product, so SET NULL cannot fail');
    }

    public function test_r13_deleting_a_catalog_product_deletes_the_remembered_links(): void
    {
        $product = CatalogProduct::factory()->create();
        $other = CatalogProduct::factory()->create();
        $userId = User::factory()->create()->id;
        DB::table('receipt_description_links')->insert($this->linkRow($userId, $product->id, ['description_key' => 'a', 'description' => 'A']));
        DB::table('receipt_description_links')->insert($this->linkRow($userId, $other->id, ['description_key' => 'b', 'description' => 'B']));

        DB::table('catalog_products')->where('id', $product->id)->delete();

        $this->assertSame(['b'], DB::table('receipt_description_links')->pluck('description_key')->all());
    }

    public function test_r2_deleting_a_receipt_deletes_its_lines_only(): void
    {
        $userId = User::factory()->create()->id;
        $gone = $this->newReceiptId($userId);
        $kept = $this->newReceiptId($userId);
        DB::table('receipt_lines')->insert($this->lineRow($gone));
        DB::table('receipt_lines')->insert($this->lineRow($kept));

        DB::table('receipts')->where('id', $gone)->delete();

        $this->assertSame(0, DB::table('receipt_lines')->where('receipt_id', $gone)->count());
        $this->assertSame(1, DB::table('receipt_lines')->where('receipt_id', $kept)->count());
    }

    public function test_r2_deleting_a_user_cascades_to_receipts_lines_and_links(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $product = CatalogProduct::factory()->create();
        $receiptId = $this->newReceiptId($user->id);
        $otherReceiptId = $this->newReceiptId($other->id);
        DB::table('receipt_lines')->insert($this->lineRow($receiptId));
        DB::table('receipt_lines')->insert($this->lineRow($otherReceiptId));
        DB::table('receipt_description_links')->insert($this->linkRow($user->id, $product->id));
        DB::table('receipt_description_links')->insert($this->linkRow($other->id, $product->id));

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertSame(0, DB::table('receipts')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('receipt_lines')->where('receipt_id', $receiptId)->count());
        $this->assertSame(0, DB::table('receipt_description_links')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('receipts')->where('user_id', $other->id)->count());
        $this->assertSame(1, DB::table('receipt_lines')->where('receipt_id', $otherReceiptId)->count());
        $this->assertSame(1, DB::table('receipt_description_links')->where('user_id', $other->id)->count());
    }
}
