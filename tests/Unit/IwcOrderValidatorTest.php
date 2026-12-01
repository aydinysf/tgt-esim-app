<?php

namespace Tests\Unit;

use App\Services\IwcOrderValidator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class IwcOrderValidatorTest extends TestCase
{
    private function samplePremiumCardFields(): array
    {
        return [
            ['key' => 'hotel_name', 'label' => 'Hotel Name', 'type' => 'text', 'required' => true, 'sort_order' => 0, 'variant_ids' => [], 'applies_to_all_variants' => true, 'options' => []],
            ['key' => 'age', 'label' => 'Age', 'type' => 'number', 'required' => true, 'sort_order' => 0, 'variant_ids' => [139], 'applies_to_all_variants' => false, 'options' => []],
            ['key' => 'long_textttt', 'label' => 'long_texttttt', 'type' => 'textarea', 'required' => true, 'sort_order' => 0, 'variant_ids' => [3], 'applies_to_all_variants' => false, 'options' => []],
            ['key' => 'new_email', 'label' => 'new_email', 'type' => 'email', 'required' => true, 'sort_order' => 0, 'variant_ids' => [3], 'applies_to_all_variants' => false, 'options' => []],
            ['key' => 'new_date_time', 'label' => 'new_date_time', 'type' => 'datetime', 'required' => true, 'sort_order' => 0, 'variant_ids' => [3], 'applies_to_all_variants' => false, 'options' => []],
            ['key' => 'new_select', 'label' => 'new_select', 'type' => 'select', 'required' => true, 'sort_order' => 6666, 'variant_ids' => [], 'applies_to_all_variants' => true, 'options' => ['New 1', 'New 2']],
        ];
    }

    public function test_whitelist_excludes_disallowed_variant_fields_for_adult(): void
    {
        $fields = $this->samplePremiumCardFields();
        $incoming = [
            'hotel_name' => 'Hilton Istanbul',
            'age' => '30', // Child-only (139), MUST be stripped for Adult (3)
            'long_textttt' => 'Notes here',
            'new_email' => 'guest@example.com',
            'new_date_time' => '2026-12-05T14:30',
            'new_select' => 'New 1',
            'extra_hacker_key' => 'should_not_pass',
        ];

        $whitelisted = IwcOrderValidator::whitelistRequiredData($incoming, $fields, 3);
        $keys = array_column($whitelisted, 'key');

        $this->assertNotContains('age', $keys);
        $this->assertNotContains('extra_hacker_key', $keys);
        $this->assertContains('hotel_name', $keys);
        $this->assertContains('long_textttt', $keys);
        $this->assertContains('new_email', $keys);
        $this->assertContains('new_date_time', $keys);
        $this->assertContains('new_select', $keys);

        // Verify datetime-local normalized to space format
        $dtItem = array_values(array_filter($whitelisted, fn ($i) => $i['key'] === 'new_date_time'))[0];
        $this->assertSame('2026-12-05 14:30', $dtItem['value']);
    }

    public function test_whitelist_filters_correctly_for_child_and_basilica_variants(): void
    {
        $fields = $this->samplePremiumCardFields();

        $childKeys = array_column(IwcOrderValidator::getAllowedFieldsForVariant($fields, 139), 'key');
        $this->assertEqualsCanonicalizing(['hotel_name', 'age', 'new_select'], $childKeys);

        $basilicaKeys = array_column(IwcOrderValidator::getAllowedFieldsForVariant($fields, 144), 'key');
        $this->assertEqualsCanonicalizing(['hotel_name', 'new_select'], $basilicaKeys);
    }

    public function test_date_validation_blocks_today_and_past_dates_in_istanbul_timezone(): void
    {
        $now = Carbon::create(2026, 12, 1, 15, 0, 0, 'Europe/Istanbul');

        $today = IwcOrderValidator::validateServiceDateTime('2026-12-01', '00:00', 'time_period', $now);
        $this->assertFalse($today['valid']);

        $past = IwcOrderValidator::validateServiceDateTime('2026-11-30', '10:00', 'time_point', $now);
        $this->assertFalse($past['valid']);

        $tomorrowPeriod = IwcOrderValidator::validateServiceDateTime('2026-12-02', null, 'time_period', $now);
        $this->assertTrue($tomorrowPeriod['valid']);
        $this->assertSame('2026-12-02 00:00', $tomorrowPeriod['full_service_date']);

        $tomorrowPointMissingTime = IwcOrderValidator::validateServiceDateTime('2026-12-02', '', 'time_point', $now);
        $this->assertFalse($tomorrowPointMissingTime['valid']);

        $tomorrowPoint = IwcOrderValidator::validateServiceDateTime('2026-12-02', '19:30', 'time_point', $now);
        $this->assertTrue($tomorrowPoint['valid']);
        $this->assertSame('2026-12-02 19:30', $tomorrowPoint['full_service_date']);
    }

    public function test_phone_normalization_and_validation(): void
    {
        $trLocal = IwcOrderValidator::normalizeAndValidatePhone('5077618346');
        $this->assertTrue($trLocal['valid']);
        $this->assertSame('+905077618346', $trLocal['normalized']);

        $trZero = IwcOrderValidator::normalizeAndValidatePhone('0507 761 83 46');
        $this->assertTrue($trZero['valid']);
        $this->assertSame('+905077618346', $trZero['normalized']);

        $uk = IwcOrderValidator::normalizeAndValidatePhone('+44 7911 123456');
        $this->assertTrue($uk['valid']);
        $this->assertSame('+447911123456', $uk['normalized']);

        // Reject junk numbers reported in QA
        $this->assertFalse(IwcOrderValidator::normalizeAndValidatePhone('33333')['valid']);
        $this->assertFalse(IwcOrderValidator::normalizeAndValidatePhone('5555555555555555555')['valid']);
        $this->assertFalse(IwcOrderValidator::normalizeAndValidatePhone('5555555555')['valid']);
        $this->assertFalse(IwcOrderValidator::normalizeAndValidatePhone('123213123')['valid']);
        $this->assertFalse(IwcOrderValidator::normalizeAndValidatePhone('123')['valid']);
    }

    public function test_extract_full_iwc_errors_preserves_all_validation_items(): void
    {
        $iwcResponse = [
            'status' => false,
            'message' => 'The required data key [age] is not allowed for the selected variants. (and 2 more errors)',
            'errors' => [
                'required_data.0.key' => ['The required data key [age] is not allowed for the selected variants.'],
                'required_data.1.value' => ['The new_email field must be a valid email address.'],
                'service_date' => ['Service date cannot be in the past.'],
            ],
        ];

        $extracted = IwcOrderValidator::extractIwcErrors($iwcResponse);

        $this->assertCount(3, $extracted['details']);
        $this->assertStringContainsString('Service date cannot be in the past.', $extracted['summary']);
        $this->assertStringContainsString('new_email', $extracted['summary']);
    }

    public function test_mask_sensitive_data_hides_pii(): void
    {
        $masked = IwcOrderValidator::maskSensitiveData([
            'first_name' => 'Ahmet',
            'last_name' => 'Yilmaz',
            'email' => 'ahmet.yilmaz@example.com',
            'phone_number' => '+905077618346',
            'required_data' => [
                ['key' => 'new_email', 'value' => 'secret@example.com'],
                ['key' => 'hotel_name', 'value' => 'Hilton'],
            ],
        ]);

        $this->assertNotSame('Ahmet', $masked['first_name']);
        $this->assertSame('ah***@example.com', $masked['email']);
        $this->assertStringContainsString('*', $masked['phone_number']);
        $this->assertSame('***MASKED***', $masked['required_data'][0]['value']);
        $this->assertSame('Hilton', $masked['required_data'][1]['value']);
    }
}
