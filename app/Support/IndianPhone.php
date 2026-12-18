<?php

namespace App\Support;

use App\Models\User;
use SignageFlow\Hrms\Models\Employee;

class IndianPhone
{
    /**
     * Normalize an Indian phone number to 10 digits without leading 0 or +91/91 prefix.
     */
    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return null;
        }

        // Strip leading zeroes (e.g. 09876543210, 00919876543210)
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return null;
        }

        // Strip India country code '91' when followed by a 10-digit number
        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $afterCountry = ltrim(substr($digits, 2), '0');
            if (strlen($afterCountry) === 10) {
                $digits = $afterCountry;
            }
        }

        return $digits;
    }

    public static function isValid10Digit(?string $raw): bool
    {
        $normalized = self::normalize($raw);

        return $normalized !== null && preg_match('/^[1-9]\d{9}$/', $normalized) === 1;
    }

    /**
     * Format as Meta WhatsApp Cloud API E.164 number (91 + 10-digit Indian mobile).
     */
    public static function toWhatsAppE164(?string $raw): ?string
    {
        $normalized = self::normalize($raw);
        if ($normalized === null || preg_match('/^[1-9]\d{9}$/', $normalized) !== 1) {
            return null;
        }

        return '91'.$normalized;
    }

    /**
     * Check whether another Employee already uses this normalized 10-digit phone.
     */
    public static function findDuplicateEmployeeId(string $tenDigits, ?int $ignoreEmployeeId = null): ?int
    {
        if (strlen($tenDigits) !== 10) {
            return null;
        }

        $suffix = substr($tenDigits, -4);
        $candidates = Employee::query()
            ->when($ignoreEmployeeId, fn ($q) => $q->where('id', '!=', $ignoreEmployeeId))
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'LIKE', '%'.$suffix.'%')
            ->get(['id', 'phone']);

        foreach ($candidates as $emp) {
            if (self::normalize((string) $emp->phone) === $tenDigits) {
                return (int) $emp->id;
            }
        }

        return null;
    }

    /**
     * Check whether another User already uses this normalized 10-digit phone.
     */
    public static function findDuplicateUserId(string $tenDigits, ?int $ignoreUserId = null): ?int
    {
        if (strlen($tenDigits) !== 10) {
            return null;
        }

        $suffix = substr($tenDigits, -4);
        $candidates = User::query()
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'LIKE', '%'.$suffix.'%')
            ->get(['id', 'phone']);

        foreach ($candidates as $user) {
            if (self::normalize((string) $user->phone) === $tenDigits) {
                return (int) $user->id;
            }
        }

        return null;
    }
}
