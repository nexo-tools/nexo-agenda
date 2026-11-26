<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * Every phone number Agenda asks for: the client's on a booking (the public
 * form and the one the owner fills in) and the business's WhatsApp.
 *
 * Copied from nexoevents' App\Support\AttendeePhone (PLAN 10.16, commit
 * 7455f52, 2026-11-23) and adapted: Agenda always offers its phone fields, so
 * there is no on/off switch, and the same reading serves several fields, so
 * the validation and the request helpers take the field name. The country
 * selector of field "x" is posted as "x_country".
 *
 * One place for the country list, reading what a person typed and turning a
 * stored number into what the owner sees and taps, so the forms, the requests,
 * the schedule, the client list, the emails and the storefront cannot disagree
 * about any of it. The reading is libphonenumber's — Google's metadata,
 * bundled, no request at runtime: it knows each country's lengths, area codes
 * and how its numbers are grouped, which a regex in this file never could.
 */
final class Phone
{
    /** Max typed length — the columns are varchar; E.164 needs at most 16. */
    public const MAX = 30;

    /** An optional leading "+", then digits, spaces, "()", "-" and ".". */
    public const PATTERN = '/^\+?[0-9 ().\-]+$/';

    /** Where the selector starts when NEXO_PHONE_COUNTRY is not a listed country. */
    private const FALLBACK_COUNTRY = 'AR';

    /** The country the selector starts on (ISO 3166-1 alpha-2). */
    public static function defaultCountry(): string
    {
        $country = strtoupper((string) config('nexo.phone_country'));

        return array_key_exists($country, self::countryNames()) ? $country : self::FALLBACK_COUNTRY;
    }

    /** @return list<string> */
    public static function countryCodes(): array
    {
        return array_keys(self::countryNames());
    }

    /**
     * The selector's options in the visitor's language: the instance's country
     * first, then every other one in alphabetical order, each with its code.
     *
     * @return array<string, string> code => "Argentina (+54)"
     */
    public static function countryOptions(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $options = [];

        foreach (self::countryNames() as $code => $name) {
            $options[$code] = $name.' (+'.$util->getCountryCodeForRegion($code).')';
        }

        $default = self::defaultCountry();

        return [$default => $options[$default]] + $options;
    }

    public static function countryName(string $code): string
    {
        return self::countryNames()[$code] ?? $code;
    }

    /**
     * What the person typed, read as a number of $country — unless it starts
     * with "+", which carries its own country code whatever $country says.
     * Null unless it is a number that country actually hands out (length and
     * area code), so "15 2345-6789" with no area code is not one.
     */
    public static function parse(string $typed, string $country): ?PhoneNumber
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($typed, $country);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $number : null;
    }

    /** E.164 ("+5491123456789") — what is stored — or null if it is not a number. */
    public static function normalize(string $typed, string $country): ?string
    {
        $number = self::parse($typed, $country);

        return $number === null ? null : PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::E164);
    }

    /**
     * Validation for a phone field and its country selector. Optional: an
     * empty field passes. A filled one has to be a number its country hands
     * out, so the owner never gets one WhatsApp cannot open — and the person
     * is still on the form and can fix it, or leave it empty.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $field, Request $request): array
    {
        return [
            "{$field}_country" => ['nullable', 'string', Rule::in(self::countryCodes())],
            $field => [
                'bail',
                'nullable',
                'string',
                'max:'.self::MAX,
                'regex:'.self::PATTERN,
                function (string $attribute, mixed $value, Closure $fail) use ($field, $request): void {
                    $typed = (string) $value;
                    $country = self::countryFrom($request, $field);

                    if (self::parse($typed, $country) !== null) {
                        return;
                    }

                    $fail(str_starts_with($typed, '+')
                        ? __('That doesn\'t look like a valid phone number. Check the country code and the area code.')
                        : __('That doesn\'t look like a valid number for :country. Check the area code, or choose another country.', [
                            'country' => self::countryName($country),
                        ]));
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $field): array
    {
        return [
            "{$field}.regex" => __('Use only digits, spaces, parentheses, dashes, dots and an optional + at the start.'),
        ];
    }

    /** The validated phone to store: E.164, or null when it was left empty. */
    public static function fromRequest(Request $request, string $field): ?string
    {
        $typed = trim((string) $request->input($field, ''));

        return $typed === '' ? null : self::normalize($typed, self::countryFrom($request, $field));
    }

    /**
     * The country the number was typed for: the selector's, or the instance's
     * when the selector is missing (a form cached from before it existed) or
     * names no listed country. A number that starts with "+" ignores this.
     */
    public static function countryFrom(Request $request, string $field): string
    {
        $country = strtoupper(trim((string) $request->input("{$field}_country", '')));

        return in_array($country, self::countryCodes(), true) ? $country : self::defaultCountry();
    }

    /**
     * A stored number put back into the form to edit: the selector on its
     * country and the number in that country's international writing. One
     * that does not read as a number comes back as it was typed.
     *
     * @return array{country: string, number: string}
     */
    public static function forInput(?string $stored): array
    {
        if ($stored === null || trim($stored) === '') {
            return ['country' => self::defaultCountry(), 'number' => ''];
        }

        $number = self::parse($stored, self::defaultCountry());

        if ($number === null) {
            return ['country' => self::defaultCountry(), 'number' => $stored];
        }

        // The same writing the owner sees everywhere else (present()), so an
        // Argentine mobile saved without its 9 comes back with it.
        $util = PhoneNumberUtil::getInstance();
        $number = self::asArgentineMobile($number);
        $region = (string) $util->getRegionCodeForNumber($number);

        return [
            'country' => in_array($region, self::countryCodes(), true) ? $region : self::defaultCountry(),
            'number' => $util->format($number, PhoneNumberFormat::INTERNATIONAL),
        ];
    }

    /**
     * What the owner sees and taps for a stored number: E.164, or whatever was
     * typed before numbers were read (2026-11-26), read with the instance's
     * country. One that still does not read as a number is shown and dialled
     * as it was typed.
     *
     * @return array{display: string, tel: string, whatsapp: string|null, country: string|null}
     */
    public static function present(string $stored): array
    {
        $number = self::parse($stored, self::defaultCountry());

        if ($number === null) {
            $plus = str_starts_with(ltrim($stored), '+') ? '+' : '';
            $digits = (string) preg_replace('/\D+/', '', $stored);

            return ['display' => $stored, 'tel' => 'tel:'.$plus.$digits, 'whatsapp' => null, 'country' => null];
        }

        $util = PhoneNumberUtil::getInstance();
        $number = self::asArgentineMobile($number);
        $e164 = $util->format($number, PhoneNumberFormat::E164);
        $region = (string) $util->getRegionCodeForNumber($number);

        return [
            'display' => $util->format($number, PhoneNumberFormat::INTERNATIONAL),
            'tel' => 'tel:'.$e164,
            // A plain landline has no WhatsApp; anything that may be a mobile does.
            'whatsapp' => $util->getNumberType($number) === PhoneNumberType::FIXED_LINE ? null : 'https://wa.me/'.substr($e164, 1),
            // The owner's own country goes without saying; any other is named.
            'country' => $region === self::defaultCountry() ? null : self::countryName($region),
        ];
    }

    /**
     * An Argentine mobile written without its 9 (or its 15) reads as a
     * landline: "11 2345-6789". In a field that asks for a WhatsApp it is
     * almost always a mobile, and WhatsApp only finds Argentine mobiles as
     * +54 9 …, so it is shown and linked as one — the same rule nexoevents
     * settled on 2026-11-23. A real landline gets a 9 it does not have: the
     * accepted cost. Storage keeps what was typed, so the rule lives here only.
     */
    private static function asArgentineMobile(PhoneNumber $number): PhoneNumber
    {
        $util = PhoneNumberUtil::getInstance();

        if ($util->getRegionCodeForNumber($number) !== 'AR' || $util->getNumberType($number) !== PhoneNumberType::FIXED_LINE) {
            return $number;
        }

        $mobile = self::parse('+549'.$util->getNationalSignificantNumber($number), 'AR');

        return $mobile !== null && $util->getNumberType($mobile) === PhoneNumberType::MOBILE ? $mobile : $number;
    }

    /**
     * Code => name in the visitor's language and alphabetical order, from
     * lang/{locale}/countries.php (scripts/generate-countries.php).
     *
     * @return array<string, string>
     */
    private static function countryNames(): array
    {
        /** @var array<string, string>|string $names */
        $names = trans('countries');

        return is_array($names) ? $names : [];
    }
}
