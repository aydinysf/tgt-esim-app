<?php

namespace App\Services;

use App\Models\IwcProduct;
use Carbon\Carbon;

class IwcOrderValidator
{
    public const TIMEZONE = 'Europe/Istanbul';

    /**
     * Determine if a single required_order_data field definition is allowed for the given variant ID.
     */
    public static function isFieldAllowedForVariant(array $field, ?int $variantId): bool
    {
        if (!empty($field['applies_to_all_variants'])) {
            return true;
        }

        $variantIds = $field['variant_ids'] ?? null;

        if (is_array($variantIds) && count($variantIds) > 0) {
            if ($variantId === null) {
                return false;
            }
            $normalizedIds = array_map('intval', $variantIds);
            return in_array((int) $variantId, $normalizedIds, true);
        }

        // Backwards compatibility: if IWC omits both applies_to_all_variants and variant_ids
        if (!array_key_exists('applies_to_all_variants', $field)) {
            return true;
        }

        return false;
    }

    /**
     * Return sorted required_order_data definitions allowed for a specific variant.
     */
    public static function getAllowedFieldsForVariant(array $requiredOrderData, ?int $variantId): array
    {
        $allowed = [];

        foreach ($requiredOrderData as $field) {
            if (!is_array($field) || empty($field['key'])) {
                continue;
            }

            if (self::isFieldAllowedForVariant($field, $variantId)) {
                $allowed[] = $field;
            }
        }

        usort($allowed, fn (array $a, array $b) => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

        return $allowed;
    }

    /**
     * Filter an arbitrary required_data payload (list of {key, value} items OR associative key=>value map)
     * strictly against the whitelist of allowed keys for the selected variant.
     *
     * @return array<int, array{key: string, value: string}>
     */
    public static function whitelistRequiredData(array $input, array $productRequiredOrderData, ?int $variantId): array
    {
        $allowedFields = self::getAllowedFieldsForVariant($productRequiredOrderData, $variantId);
        $allowedByKey = [];
        foreach ($allowedFields as $field) {
            $allowedByKey[$field['key']] = $field;
        }

        // Normalize input into key => value map
        $map = [];
        foreach ($input as $k => $v) {
            if (is_array($v) && array_key_exists('key', $v)) {
                $key = (string) $v['key'];
                $val = $v['value'] ?? null;
                if ($key !== '' && $val !== null && $val !== '') {
                    $map[$key] = self::normalizeFieldValue($allowedByKey[$key] ?? [], (string) $val);
                }
            } elseif (is_string($k) && $v !== null && $v !== '') {
                $map[$k] = self::normalizeFieldValue($allowedByKey[$k] ?? [], (string) $v);
            }
        }

        $filtered = [];
        foreach ($allowedFields as $field) {
            $key = $field['key'];
            if (array_key_exists($key, $map) && $map[$key] !== '') {
                $filtered[] = [
                    'key' => $key,
                    'value' => $map[$key],
                ];
            }
        }

        return $filtered;
    }

    /**
     * Validate required_data against the selected variant's rules.
     *
     * @return array{valid: bool, errors: array<string, string>, payload: array<int, array{key: string, value: string}>, hotel_name: ?string}
     */
    public static function validateAndBuildRequiredData(array $rawInput, array $productRequiredOrderData, ?int $variantId): array
    {
        $allowedFields = self::getAllowedFieldsForVariant($productRequiredOrderData, $variantId);
        $errors = [];
        $payload = [];
        $hotelName = null;

        foreach ($allowedFields as $field) {
            $key = $field['key'];
            $label = $field['label'] ?? ucfirst(str_replace('_', ' ', $key));
            $type = strtolower((string) ($field['type'] ?? 'text'));
            $isRequired = !empty($field['required']);
            $options = is_array($field['options'] ?? null) ? $field['options'] : [];

            $rawVal = $rawInput[$key] ?? null;
            $val = is_scalar($rawVal) ? trim((string) $rawVal) : '';

            if ($isRequired && $val === '') {
                $errors["required_data.{$key}"] = "{$label} alanı seçilen paket için zorunludur.";
                continue;
            }

            if ($val === '') {
                continue;
            }

            // Type-specific validation
            if ($type === 'email' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                $errors["required_data.{$key}"] = "{$label} geçerli bir e-posta adresi olmalıdır.";
                continue;
            }

            if ($type === 'number' && !is_numeric($val)) {
                $errors["required_data.{$key}"] = "{$label} sayısal bir değer olmalıdır.";
                continue;
            }

            if ($type === 'select' && !empty($options) && !in_array($val, $options, true)) {
                $errors["required_data.{$key}"] = "{$label} için geçerli bir seçenek seçilmelidir.";
                continue;
            }

            $normalizedVal = self::normalizeFieldValue($field, $val);
            $payload[] = [
                'key' => $key,
                'value' => $normalizedVal,
            ];

            if ($key === 'hotel_name') {
                $hotelName = $normalizedVal;
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'payload' => $payload,
            'hotel_name' => $hotelName,
        ];
    }

    /**
     * Normalize field values (e.g. HTML5 datetime-local "YYYY-MM-DDTHH:mm" -> "YYYY-MM-DD HH:mm").
     */
    protected static function normalizeFieldValue(array $field, string $value): string
    {
        $value = trim($value);
        $type = strtolower((string) ($field['type'] ?? 'text'));

        if ($type === 'datetime' && str_contains($value, 'T')) {
            $value = str_replace('T', ' ', $value);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
                $value = substr($value, 0, 16);
            }
        }

        return $value;
    }

    /**
     * Return minimum bookable date (tomorrow in Europe/Istanbul).
     */
    public static function getMinServiceDate(?Carbon $now = null): string
    {
        $tzNow = ($now ? $now->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE));
        return $tzNow->addDay()->format('Y-m-d');
    }

    /**
     * Validate service_date and service_time in Europe/Istanbul timezone.
     * Blocks today and past dates so IWC never rejects with "Service date cannot be in the past".
     *
     * @return array{valid: bool, error: ?string, full_service_date: ?string}
     */
    public static function validateServiceDateTime(
        string $serviceDate,
        ?string $serviceTime,
        string $availabilityType,
        ?Carbon $now = null
    ): array {
        $tzNow = ($now ? $now->copy()->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE));

        try {
            $parsedDate = Carbon::createFromFormat('Y-m-d', trim($serviceDate), self::TIMEZONE);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== trim($serviceDate)) {
                return ['valid' => false, 'error' => 'Geçerli bir rezervasyon tarihi seçiniz (YYYY-AA-GG).', 'full_service_date' => null];
            }
        } catch (\Throwable $e) {
            return ['valid' => false, 'error' => 'Geçerli bir rezervasyon tarihi seçiniz.', 'full_service_date' => null];
        }

        if ($parsedDate->copy()->startOfDay()->lte($tzNow->copy()->startOfDay())) {
            return [
                'valid' => false,
                'error' => 'Bugün veya geçmiş bir tarih için rezervasyon yapılamaz. Lütfen en erken yarın (' . self::getMinServiceDate($tzNow) . ') için tarih seçiniz.',
                'full_service_date' => null,
            ];
        }

        if ($availabilityType === 'time_point') {
            $cleanTime = trim((string) $serviceTime);
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $cleanTime)) {
                return ['valid' => false, 'error' => 'Bu tur için geçerli bir saat slotu seçmeniz zorunludur.', 'full_service_date' => null];
            }
            $timePart = $cleanTime;
        } else {
            $timePart = '00:00';
        }

        return [
            'valid' => true,
            'error' => null,
            'full_service_date' => $parsedDate->format('Y-m-d') . ' ' . $timePart,
        ];
    }

    /**
     * Validate selected variant exists on product and return its normalized metadata.
     */
    public static function findVariantOnProduct(IwcProduct $product, int|string $variantId, ?array $liveVariants = null): ?array
    {
        $variants = !empty($liveVariants) ? $liveVariants : ($product->variants_data ?? []);

        if (empty($variants)) {
            if ((int) $variantId === 0) {
                return [
                    'id' => 0,
                    'label' => 'Standart Katılım',
                    'price' => (float) $product->price,
                ];
            }
            return null;
        }

        foreach ($variants as $v) {
            if ((string) ($v['id'] ?? '') === (string) $variantId) {
                $label = is_array($v['label'] ?? null)
                    ? ($v['label']['tr'] ?? $v['label']['en'] ?? reset($v['label']))
                    : ($v['label'] ?? 'Standart Katılım');
                $price = (float) ($v['price']['amount'] ?? $product->price);

                return [
                    'id' => (int) $v['id'],
                    'label' => trim((string) $label) !== '' ? trim((string) $label) : 'Standart Katılım',
                    'price' => $price,
                    'raw' => $v,
                ];
            }
        }

        return null;
    }

    /**
     * Normalize and validate a phone number to E.164 format.
     * Supports Turkish local formats (5077618346, 05077618346, 905077618346 -> +905077618346)
     * and international numbers (+44..., +1..., +49..., 0049...).
     *
     * @return array{valid: bool, normalized: ?string, error: ?string}
     */
    public static function normalizeAndValidatePhone(string $rawPhone): array
    {
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim($rawPhone));

        if ($cleaned === '' || !preg_match('/^\+?\d+$/', $cleaned)) {
            return [
                'valid' => false,
                'normalized' => null,
                'error' => 'Geçerli bir telefon numarası giriniz (Örn: +905321234567).',
            ];
        }

        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+' . substr($cleaned, 2);
        }

        // Turkish local normalization; non-Turkish numbers must explicitly include '+' or '00' country code
        if (!str_starts_with($cleaned, '+')) {
            if (preg_match('/^0(5\d{9}|[2-4]\d{9})$/', $cleaned)) {
                $cleaned = '+90' . substr($cleaned, 1);
            } elseif (preg_match('/^(5\d{9}|[2-4]\d{9})$/', $cleaned)) {
                $cleaned = '+90' . $cleaned;
            } elseif (preg_match('/^90[2-5]\d{9}$/', $cleaned)) {
                $cleaned = '+' . $cleaned;
            } else {
                return [
                    'valid' => false,
                    'normalized' => null,
                    'error' => 'Lütfen ülke koduyla birlikte geçerli bir telefon numarası giriniz (Örn: +905321234567 veya 05321234567).',
                ];
            }
        }

        // Strict E.164 check: + followed by country code [1-9] and 7..14 more digits (total 8..15 digits)
        if (!preg_match('/^\+[1-9]\d{7,14}$/', $cleaned)) {
            return [
                'valid' => false,
                'normalized' => null,
                'error' => 'Telefon numarası uluslararası E.164 formatında olmalıdır (8-15 rakam, örn: +905321234567).',
            ];
        }

        $digitsOnly = substr($cleaned, 1);

        // Turkish numbers (+90) must be strictly 12 digits (+90 + 10-digit subscriber number)
        if (str_starts_with($cleaned, '+90') && strlen($digitsOnly) !== 12) {
            return [
                'valid' => false,
                'normalized' => null,
                'error' => 'Türkiye telefon numaraları +90 ile birlikte 12 rakam olmalıdır (Örn: +905321234567).',
            ];
        }

        // Reject trivial junk numbers: all identical digits or simple repeated blocks (e.g. 5555555555, 123123123)
        $subscriber = substr($digitsOnly, 2);
        if (
            preg_match('/^(\d)\1+$/', $digitsOnly)
            || ($subscriber !== '' && preg_match('/^(\d)\1+$/', $subscriber))
            || ($subscriber !== '' && preg_match('/^(\d{2,3})\1{2,}$/', $subscriber))
        ) {
            return [
                'valid' => false,
                'normalized' => null,
                'error' => 'Lütfen geçerli bir telefon numarası giriniz (tekrarlayan rakamlar kabul edilmez).',
            ];
        }

        return [
            'valid' => true,
            'normalized' => $cleaned,
            'error' => null,
        ];
    }

    /**
     * Extract full error list from an IWC API response so "(and N more errors)" is never lost.
     *
     * @return array{summary: string, details: array<int, string>, raw_errors: array}
     */
    public static function extractIwcErrors(array $iwcResult): array
    {
        $details = [];
        $rawErrors = is_array($iwcResult['errors'] ?? null) ? $iwcResult['errors'] : [];

        // Also parse raw_body if errors weren't unpacked
        if (empty($rawErrors) && !empty($iwcResult['raw_body']) && is_string($iwcResult['raw_body'])) {
            $decoded = json_decode($iwcResult['raw_body'], true);
            if (is_array($decoded) && !empty($decoded['errors']) && is_array($decoded['errors'])) {
                $rawErrors = $decoded['errors'];
            }
        }

        foreach ($rawErrors as $field => $messages) {
            if (is_array($messages)) {
                foreach ($messages as $m) {
                    if (is_string($m) && trim($m) !== '') {
                        $details[] = is_string($field) ? "[{$field}] {$m}" : $m;
                    }
                }
            } elseif (is_string($messages) && trim($messages) !== '') {
                $details[] = is_string($field) ? "[{$field}] {$messages}" : $messages;
            }
        }

        $topMessage = trim((string) ($iwcResult['message'] ?? ''));
        if (empty($details) && $topMessage !== '') {
            $details[] = $topMessage;
        }

        $summary = !empty($details)
            ? implode(' | ', $details)
            : ($topMessage !== '' ? $topMessage : 'IWC API sipariş kaydı oluşturulamadı.');

        return [
            'summary' => $summary,
            'details' => $details,
            'raw_errors' => $rawErrors,
        ];
    }

    /**
     * Mask personally identifiable information (PII) before logging IWC payloads/responses.
     */
    public static function maskSensitiveData(array $data): array
    {
        $masked = $data;

        foreach (['first_name', 'last_name', 'customer_first_name', 'customer_last_name'] as $nameKey) {
            if (!empty($masked[$nameKey]) && is_string($masked[$nameKey])) {
                $val = $masked[$nameKey];
                $masked[$nameKey] = mb_substr($val, 0, 1) . str_repeat('*', max(2, mb_strlen($val) - 1));
            }
        }

        foreach (['email', 'customer_email'] as $emailKey) {
            if (!empty($masked[$emailKey]) && is_string($masked[$emailKey]) && str_contains($masked[$emailKey], '@')) {
                [$local, $domain] = explode('@', $masked[$emailKey], 2);
                $masked[$emailKey] = mb_substr($local, 0, 2) . '***@' . $domain;
            }
        }

        foreach (['phone_number', 'customer_phone'] as $phoneKey) {
            if (!empty($masked[$phoneKey]) && is_string($masked[$phoneKey])) {
                $p = $masked[$phoneKey];
                $len = strlen($p);
                $masked[$phoneKey] = $len > 6 ? substr($p, 0, 4) . str_repeat('*', $len - 6) . substr($p, -2) : '***';
            }
        }

        if (!empty($masked['required_data']) && is_array($masked['required_data'])) {
            foreach ($masked['required_data'] as $idx => $item) {
                if (is_array($item) && isset($item['key'], $item['value'])) {
                    $k = strtolower((string) $item['key']);
                    if (str_contains($k, 'email') || str_contains($k, 'phone') || str_contains($k, 'passport') || str_contains($k, 'name')) {
                        $masked['required_data'][$idx]['value'] = '***MASKED***';
                    }
                }
            }
        }

        return $masked;
    }
}
