<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\I18n\Translator;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator(new Translator(dirname(__DIR__, 3) . '/lang', 'en', 'en'));
    }

    public function test_it_returns_only_validated_and_cast_keys(): void
    {
        $data = $this->validator->validate(
            ['name' => '  Shawarma ', 'qty' => '3', 'is_active' => '1', 'role' => 'admin', 'note' => ''],
            ['name' => 'required|string|max:120', 'qty' => 'required|integer|min:1', 'is_active' => 'boolean', 'note' => 'nullable|string'],
        );

        $this->assertSame(['name' => 'Shawarma', 'qty' => 3, 'is_active' => true, 'note' => null], $data);
        $this->assertArrayNotHasKey('role', $data, 'Unexpected keys must never pass through (mass assignment).');
    }

    public function test_it_collects_messages_per_field(): void
    {
        try {
            $this->validator->validate(
                ['email' => 'not-an-email', 'price' => '1.999', 'type' => 'delivery'],
                ['name' => 'required', 'email' => 'email', 'price' => 'money', 'type' => 'in:dine_in,takeaway'],
            );
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertSame(['name', 'email', 'price', 'type'], array_keys($errors));
            $this->assertSame('The Name field is required.', $errors['name'][0]);
        }
    }

    public function test_size_rules_depend_on_type(): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['qty' => '120'], ['qty' => 'integer|max:99']);
    }

    public function test_string_length_counts_characters_not_bytes(): void
    {
        $data = $this->validator->validate(['name' => 'شاورما'], ['name' => 'string|max:6']);
        $this->assertSame('شاورما', $data['name']);
    }

    public function test_wildcard_rules_validate_each_item(): void
    {
        $data = $this->validator->validate(
            ['items' => [['id' => '4', 'qty' => '2'], ['id' => '9', 'qty' => '1']]],
            ['items' => 'required|array|min:1', 'items.*.id' => 'required|integer', 'items.*.qty' => 'required|integer|between:1,99'],
        );

        $this->assertSame([['id' => 4, 'qty' => 2], ['id' => 9, 'qty' => 1]], $data['items']);

        try {
            $this->validator->validate(['items' => [['id' => 'x', 'qty' => 0]]], ['items.*.id' => 'integer', 'items.*.qty' => 'between:1,99|integer']);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.id', $e->errors());
            $this->assertArrayHasKey('items.0.qty', $e->errors());
        }
    }

    public function test_closures_can_add_custom_rules(): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['vat' => '123'], ['vat' => [static fn ($v) => $v === '300000000000003' ? null : 'validation.regex']]);
    }

    public function test_dates_must_be_real_calendar_days(): void
    {
        $this->assertSame(['from' => '2026-02-28'], $this->validator->validate(['from' => '2026-02-28'], ['from' => 'date']));
        $this->expectException(ValidationException::class);
        $this->validator->validate(['from' => '2026-02-30'], ['from' => 'date']);
    }

    public function test_confirmed_rule(): void
    {
        $this->expectException(ValidationException::class);
        $this->validator->validate(['password' => 'secret123', 'password_confirmation' => 'other'], ['password' => 'confirmed']);
    }
}
