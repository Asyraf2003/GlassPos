<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

use Illuminate\Validation\ValidationException;

final class NoteIntegerInput
{
    public static function parse(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '' || is_int($value)) {
            return is_int($value) ? $value : null;
        }

        $text = is_string($value) ? trim($value) : '';
        if ($field !== 'qty' && preg_match('/^(?:Rp\.?\s*)?(?:[0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+)$/iD', $text)) {
            $text = preg_replace('/[^0-9]/', '', $text);
        }
        if (is_string($text) && ctype_digit($text)) {
            $digits = ltrim($text, '0') ?: '0';
            if ((string) (int) $digits === $digits) {
                return (int) $digits;
            }
        }

        throw ValidationException::withMessages([$field => 'Masukkan bilangan bulat tanpa tanda negatif atau desimal.']);
    }
}
