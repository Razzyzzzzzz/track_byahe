<?php
declare(strict_types=1);
namespace App\Core;

/**
 * Rules (pipe separated): required, nullable, string, int, numeric, bool, email, min:n, max:n,
 * between:a,b, in:a,b,c, array, regex:/.../, phone
 * min/max apply to string length or numeric value depending on type.
 */
final class Validator
{
    /** @return array validated (and trimmed/casted) data. Throws HttpException(422). */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $out = [];
        foreach ($rules as $field => $ruleStr) {
            $rs = explode('|', $ruleStr);
            $val = $data[$field] ?? null;
            $nullable = in_array('nullable', $rs, true);
            $required = in_array('required', $rs, true);
            if (is_string($val)) $val = trim($val);
            if ($val === null || $val === '') {
                if ($required) $errors[$field][] = 'This field is required.';
                elseif (array_key_exists($field, $data)) $out[$field] = null;
                continue;
            }
            $isNum = in_array('int', $rs, true) || in_array('numeric', $rs, true);
            foreach ($rs as $r) {
                [$name, $arg] = array_pad(explode(':', $r, 2), 2, null);
                $err = match ($name) {
                    'string' => is_string($val) ? null : 'Must be text.',
                    'int' => filter_var($val, FILTER_VALIDATE_INT) !== false ? null : 'Must be a whole number.',
                    'numeric' => is_numeric($val) ? null : 'Must be a number.',
                    'bool' => in_array($val, [true, false, 0, 1, '0', '1', 'true', 'false'], true) ? null : 'Must be true or false.',
                    'email' => filter_var($val, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email address.',
                    'phone' => preg_match('/^(\+?63|0)9\d{9}$/', preg_replace('/[\s-]/', '', (string) $val)) ? null : 'Enter a valid PH mobile number.',
                    'array' => is_array($val) ? null : 'Must be a list.',
                    'in' => in_array((string) $val, explode(',', (string) $arg), true) ? null : 'Invalid choice.',
                    'regex' => preg_match((string) $arg, (string) $val) ? null : 'Invalid format.',
                    'min' => self::cmp($val, (float) $arg, $isNum, true),
                    'max' => self::cmp($val, (float) $arg, $isNum, false),
                    'between' => self::between($val, (string) $arg),
                    default => null,
                };
                if ($err) { $errors[$field][] = $err; break; }
            }
            if (!isset($errors[$field])) {
                if (in_array('int', $rs, true)) $val = (int) $val;
                elseif (in_array('numeric', $rs, true)) $val = (float) $val;
                elseif (in_array('bool', $rs, true)) $val = filter_var($val, FILTER_VALIDATE_BOOLEAN);
                $out[$field] = $val;
            }
        }
        if ($errors) throw new HttpException('Validation failed', 422, $errors);
        return $out;
    }

    private static function cmp(mixed $v, float $n, bool $isNum, bool $min): ?string
    {
        $size = $isNum ? (float) $v : (is_array($v) ? count($v) : mb_strlen((string) $v));
        if ($min && $size < $n) return $isNum ? "Must be at least $n." : "Must be at least $n characters.";
        if (!$min && $size > $n) return $isNum ? "Must be at most $n." : "Must be at most $n characters.";
        return null;
    }
    private static function between(mixed $v, string $arg): ?string
    {
        [$a, $b] = array_map('floatval', explode(',', $arg));
        return ((float) $v >= $a && (float) $v <= $b) ? null : "Must be between $a and $b.";
    }
}
