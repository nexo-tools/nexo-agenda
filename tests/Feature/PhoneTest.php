<?php

use App\Mail\NewBookingReceived;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\ClientDirectory;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use libphonenumber\PhoneNumberUtil;

/**
 * Phones with their country (copied from nexoevents' AttendeePhone, PLAN 10.16,
 * and adapted to Agenda's three fields): the client's phone on the public
 * booking form, the one the owner types for a manual appointment, and the
 * business's WhatsApp. Read with libphonenumber, stored as E.164, shown the
 * way their country writes them. Rows stored before 2026-11-26 are raw and
 * are read on display, never migrated.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-07-20 12:00:00'); // Monday 09:00 in Buenos Aires
    Mail::fake();

    $this->business = Business::factory()->create(['slug' => 'tel-test', 'name' => 'Estudio Tel']);
    $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte', 'duration_minutes' => 30]);
    $this->professional = Professional::factory()->for($this->business)->create(['name' => 'Ana']);
    $this->professional->scheduleBlocks()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @param  array<string, string>  $extra */
function bookWithPhone(string $time, array $extra = []): TestResponse
{
    return test()->post('/tel-test/reservar/'.test()->service->id, array_merge([
        'professional_id' => test()->professional->id,
        'start' => '2026-07-27 '.$time,
        'client_name' => 'Ana Pérez',
        'client_email' => 'ana@example.com',
    ], $extra));
}

function bookingFormHtml(): string
{
    return (string) test()->get('/tel-test/reservar/'.test()->service->id.'/datos?professional='.test()->professional->id.'&start=2026-07-27%2009:00')
        ->assertOk()->getContent();
}

/**
 * Every option of a country selector, in order.
 *
 * @return list<array{0: string, 1: string, 2: bool}> code, label, selected
 */
function countryOptionsOf(string $html, string $field): array
{
    preg_match('/<select\b[^>]*name="'.$field.'_country"[^>]*>(.*?)<\/select>/s', $html, $select);
    preg_match_all('/<option value="([A-Z]{2})"\s*(selected)?\s*>([^<]*)<\/option>/', $select[1] ?? '', $options, PREG_SET_ORDER);

    return array_map(
        fn (array $option): array => [$option[1], html_entity_decode($option[3], ENT_QUOTES), $option[2] !== ''],
        $options,
    );
}

function phoneBooking(string $stored): Booking
{
    return Booking::factory()->for(test()->business)->create([
        'service_id' => test()->service->id,
        'professional_id' => test()->professional->id,
        'client_phone' => $stored,
        'client_email' => null,
        'starts_at' => '2026-07-20 15:00:00',
        'ends_at' => '2026-07-20 15:30:00',
    ]);
}

it('asks for the client phone with its country, after the email, optional, labelled and described', function (): void {
    $html = bookingFormHtml();

    preg_match('/<input\b[^>]*name="client_phone"[^>]*>/', $html, $input);
    $tag = $input[0] ?? '';
    $options = countryOptionsOf($html, 'client_phone');

    expect($tag)->toContain('type="tel"')
        ->and($tag)->toContain('autocomplete="tel"')
        ->and($tag)->toContain('inputmode="tel"')
        ->and($tag)->toContain('aria-describedby="client_phone-hint"')
        ->and(str_contains($tag, 'required'))->toBeFalse('The phone must never be required.')
        ->and($html)->toContain('<label for="client_phone_country" class="sr-only">'.e(__('Phone country')).'</label>')
        ->and($html)->toContain(e(__('Only the business sees it, in case they need to reach you.')))
        ->and($options[0])->toBe(['AR', 'Argentina (+54)', true])
        ->and(array_filter(array_column($options, 2)))->toHaveCount(1)
        ->and($options)->toHaveCount(count(Phone::countryCodes()))
        ->and(array_slice($options, 1, 3))->toBe([['AF', 'Afganistán (+93)', false], ['AL', 'Albania (+355)', false], ['DE', 'Alemania (+49)', false]])
        ->and(strpos($html, 'name="client_email"') < strpos($html, 'name="client_phone_country"'))->toBeTrue('The country goes after the email.')
        ->and(strpos($html, 'name="client_phone_country"') < strpos($html, 'name="client_phone"'))->toBeTrue('The country goes before the number.');
});

it('books without a phone, and stores an empty one as null', function (): void {
    bookWithPhone('09:00')->assertSessionHasNoErrors()->assertRedirect();
    bookWithPhone('09:30', ['client_phone' => '   ', 'client_phone_country' => 'AR'])->assertSessionHasNoErrors()->assertRedirect();

    expect(Booking::pluck('client_phone')->all())->toBe([null, null]);
});

it('stores the client phone in international form (E.164), read for the chosen country unless it brings its own +', function (): void {
    bookWithPhone('09:00', ['client_phone' => '  +54 9 11 2345-6789  ', 'client_phone_country' => 'AR'])->assertSessionHasNoErrors();
    bookWithPhone('09:30', ['client_phone' => '21 99876-5432', 'client_phone_country' => 'BR'])->assertSessionHasNoErrors();
    bookWithPhone('10:00', ['client_phone' => '+55 21 99876-5432', 'client_phone_country' => 'AR'])->assertSessionHasNoErrors();
    // No selector in the post (a form cached from before 2026-11-26): the instance's country.
    bookWithPhone('10:30', ['client_phone' => '11 2345-6789'])->assertSessionHasNoErrors();

    expect(Booking::orderBy('id')->pluck('client_phone')->all())
        ->toBe(['+5491123456789', '+5521998765432', '+5521998765432', '+541123456789']);
});

it('reads the usual ways of writing an Argentine number', function (): void {
    foreach ([
        '+54 9 11 2345-6789' => '+5491123456789',
        '011 15 2345-6789' => '+5491123456789',
        '11 15 2345 6789' => '+5491123456789',
        '5491123456789' => '+5491123456789',
        '1123456789' => '+541123456789',
        '(011) 4444.5555' => '+541144445555',
        '0351 15 555-1234' => '+5493515551234',
    ] as $typed => $e164) {
        expect(Phone::normalize((string) $typed, 'AR'))->toBe($e164, "«{$typed}»");
    }
});

it('refuses letters, a misplaced +, too many characters and numbers no country hands out', function (): void {
    foreach ([
        'letters' => '11 2345 CASA',
        'plus in the middle' => '11+2345678',
        'too short' => '12-345',
        'too long' => str_repeat('1', 31),
        'no area code' => '15 2345-6789',
        'local number only' => '4444-5555',
        'a + code with a number too short for it' => '+54 11 2345',
    ] as $case => $phone) {
        bookWithPhone('09:00', ['client_phone' => $phone, 'client_phone_country' => 'AR'])->assertSessionHasErrors('client_phone');
        expect(Booking::count())->toBe(0, "The {$case} phone must not book anything.");
    }

    bookWithPhone('09:00', ['client_phone' => '21 99876-5432', 'client_phone_country' => 'AR'])
        ->assertSessionHasErrors(['client_phone' => __('That doesn\'t look like a valid number for :country. Check the area code, or choose another country.', ['country' => 'Argentina'])]);
    bookWithPhone('09:00', ['client_phone' => '+54 11 2345', 'client_phone_country' => 'AR'])
        ->assertSessionHasErrors(['client_phone' => __('That doesn\'t look like a valid phone number. Check the country code and the area code.')]);
    bookWithPhone('09:00', ['client_phone' => '11 2345-6789', 'client_phone_country' => 'XX'])
        ->assertSessionHasErrors('client_phone_country');
});

it('keeps the chosen country and what was typed after a refused number, and says why', function (): void {
    $form = '/tel-test/reservar/'.$this->service->id.'/datos?professional='.$this->professional->id.'&start=2026-07-27%2009:00';

    $html = (string) $this->from($form)->followingRedirects()
        ->post('/tel-test/reservar/'.$this->service->id, [
            'professional_id' => $this->professional->id,
            'start' => '2026-07-27 09:00',
            'client_name' => 'João',
            'client_email' => 'joao@example.com',
            'client_phone' => '21 1234',
            'client_phone_country' => 'BR',
        ])->getContent();

    preg_match('/<input\b[^>]*name="client_phone"[^>]*>/', $html, $input);
    $selected = array_values(array_filter(countryOptionsOf($html, 'client_phone'), fn (array $option): bool => $option[2]));

    expect($selected)->toBe([['BR', 'Brasil (+55)', true]])
        ->and($input[0] ?? '')->toContain('value="21 1234"')
        ->and($input[0] ?? '')->toContain('aria-invalid="true"')
        ->and($input[0] ?? '')->toContain('aria-describedby="client_phone-hint client_phone-error"')
        ->and($html)->toContain('id="client_phone-error"')
        ->and($html)->toContain(e(__('That doesn\'t look like a valid number for :country. Check the area code, or choose another country.', ['country' => 'Brasil'])))
        ->and(Booking::count())->toBe(0);
});

it('normalizes the phone of a manual appointment too', function (): void {
    $html = (string) $this->actingAs($this->business->user)->get(route('bookings.create'))->getContent();
    expect($html)->toContain('name="client_phone_country"');

    $this->actingAs($this->business->user)->post(route('bookings.store'), [
        'service_id' => $this->service->id,
        'professional_id' => $this->professional->id,
        'date' => '2026-07-20',
        'time' => '16:00',
        'client_name' => 'Walk In',
        'client_phone' => '011 15 2345-6789',
        'client_phone_country' => 'AR',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->business->user)->post(route('bookings.store'), [
        'service_id' => $this->service->id,
        'professional_id' => $this->professional->id,
        'date' => '2026-07-20',
        'time' => '17:00',
        'client_name' => 'Sin Área',
        'client_phone' => '15 2345-6789',
    ])->assertSessionHasErrors('client_phone');

    expect(Booking::sole()->client_phone)->toBe('+5491123456789');
});

it('shows the owner each phone the way its country writes it, dialling and opening WhatsApp', function (): void {
    phoneBooking('+541123456789');   // typed "11 2345-6789": an Argentine mobile without its 9
    phoneBooking('+5521998765432');  // a Brazilian mobile
    phoneBooking('+34912345678');    // a landline in Madrid

    $html = (string) $this->actingAs($this->business->user)->get(route('dashboard', ['date' => '2026-07-20']))->assertOk()->getContent();

    expect($html)->toContain('href="tel:+5491123456789" class="whitespace-nowrap text-link hover:underline">+54 9 11 2345-6789</a>')
        ->and($html)->toContain('href="https://wa.me/5491123456789?text=')
        ->and($html)->not->toContain('wa.me/541123456789')
        ->and($html)->not->toContain('(Argentina)')
        ->and($html)->toContain('>+55 21 99876-5432</a>')
        ->and($html)->toContain('(Brasil)')
        ->and($html)->toContain('href="https://wa.me/5521998765432?text=')
        ->and($html)->toContain('>+34 912 34 56 78</a>')
        ->and($html)->toContain('(España)')
        ->and($html)->not->toContain('wa.me/34912345678')
        ->and(substr_count($html, 'data-phone>'))->toBe(3);
});

it('reads numbers stored as typed before 2026-11-26 on display, and shows one that is not a number as it was', function (): void {
    $legacy = phoneBooking('(011) 4444-5555');
    $broken = phoneBooking('123456');

    $html = (string) $this->actingAs($this->business->user)->get(route('dashboard', ['date' => '2026-07-20']))->getContent();

    expect($html)->toContain('href="tel:+5491144445555" class="whitespace-nowrap text-link hover:underline">+54 9 11 4444-5555</a>')
        ->and($html)->toContain('href="tel:123456" class="whitespace-nowrap text-link hover:underline">123456</a>')
        ->and($html)->not->toContain('wa.me/123456');

    // Nothing was rewritten in the database.
    expect($legacy->fresh()->client_phone)->toBe('(011) 4444-5555')
        ->and($broken->fresh()->client_phone)->toBe('123456');

    $client = (string) $this->actingAs($this->business->user)
        ->get(route('clients.show', ['key' => '(011) 4444-5555']))->assertOk()->getContent();
    expect($client)->toContain('+54 9 11 4444-5555')
        ->and($client)->toContain('href="https://wa.me/5491144445555"');
});

it('formats the phone in the owner\'s new-booking email', function (): void {
    $booking = phoneBooking('+5491123456789');

    expect((new NewBookingReceived($booking))->render())->toContain('+54 9 11 2345-6789');
});

it('finds a client by the number written the usual way', function (): void {
    phoneBooking('+5491123456789');

    $clients = app(ClientDirectory::class)->forBusiness($this->business, '11 2345-6789');

    expect($clients)->toHaveCount(1)
        ->and($clients->first()->phone)->toBe('+5491123456789');
});

it('reads the business WhatsApp with its country in onboarding, registration and Settings', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('onboarding.store'), [
        'business_name' => 'Con WhatsApp',
        'category' => 'spa',
        'city' => 'Salta',
        'whatsapp_phone' => '0387 15 444-5566',
        'whatsapp_phone_country' => 'AR',
    ])->assertSessionHasNoErrors();
    expect($user->fresh()->business->whatsapp_phone)->toBe('+5493874445566');

    $this->actingAs(User::factory()->create())->post(route('onboarding.store'), [
        'business_name' => 'Sin Área', 'category' => 'spa', 'city' => 'Salta', 'whatsapp_phone' => '15 444-5566',
    ])->assertSessionHasErrors('whatsapp_phone');

    // Settings puts the stored number back in its country's writing, and saves it normalized.
    $this->flushSession(); // drop the refused post's old input
    $this->business->forceFill(['whatsapp_phone' => '+5521998765432'])->save();
    $owner = $this->business->user;
    $html = (string) $this->actingAs($owner)->get(route('settings.edit'))->getContent();
    preg_match('/<input\b[^>]*name="whatsapp_phone"[^>]*>/', $html, $input);
    $selected = array_values(array_filter(countryOptionsOf($html, 'whatsapp_phone'), fn (array $option): bool => $option[2]));

    expect($input[0] ?? '')->toContain('value="+55 21 99876-5432"')
        ->and($selected)->toBe([['BR', 'Brasil (+55)', true]]);

    $this->actingAs($owner)->put(route('settings.update'), [
        'name' => $this->business->name, 'category' => $this->business->category, 'city' => $this->business->city,
        'whatsapp_phone' => '11 2233-4455', 'whatsapp_phone_country' => 'AR',
    ])->assertSessionHasNoErrors();
    expect($this->business->fresh()->whatsapp_phone)->toBe('+541122334455');

    // An Argentine mobile saved without its 9 comes back to edit the way it is shown everywhere else.
    $html = (string) $this->actingAs($owner)->get(route('settings.edit'))->getContent();
    preg_match('/<input\b[^>]*name="whatsapp_phone"[^>]*>/', $html, $input);
    expect($input[0] ?? '')->toContain('value="+54 9 11 2233-4455"');

    $this->actingAs($owner)->put(route('settings.update'), [
        'name' => $this->business->name, 'category' => $this->business->category, 'city' => $this->business->city,
        'whatsapp_phone' => '',
    ])->assertSessionHasNoErrors();
    expect($this->business->fresh()->whatsapp_phone)->toBeNull();

    auth()->logout();
    config(['nexo-sso.enabled' => false]);
    $this->post('/register', [
        'name' => 'Ana', 'email' => 'ana-tel@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        'business_name' => 'Ana Tel', 'category' => 'spa', 'city' => 'Rosario',
        'whatsapp_phone' => '341 15 555-1234', 'whatsapp_phone_country' => 'AR',
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'ana-tel@example.com')->sole()->business->whatsapp_phone)->toBe('+5493415551234');
});

it('links the storefront WhatsApp to a number WhatsApp can open, even one stored as typed', function (): void {
    // Typed before 2026-11-26 without the country code: the old link was wa.me/1122334455.
    $this->business->forceFill(['whatsapp_phone' => '11 2233-4455'])->save();
    $html = (string) $this->get('/tel-test')->assertOk()->getContent();

    expect($html)->toContain('href="https://wa.me/5491122334455"')
        ->and($html)->toContain('+54 9 11 2233-4455')
        ->and($html)->not->toContain('wa.me/1122334455');

    // A plain landline gets a call link, not a WhatsApp that cannot exist.
    $this->business->forceFill(['whatsapp_phone' => '+34912345678'])->save();
    $html = (string) $this->get('/tel-test')->getContent();

    expect($html)->toContain('href="tel:+34912345678"')
        ->and($html)->not->toContain('wa.me/34912345678');
});

it('starts the selector where NEXO_PHONE_COUNTRY says, and falls back to Argentina for an unknown code', function (): void {
    config(['nexo.phone_country' => 'UY']);
    $options = countryOptionsOf(bookingFormHtml(), 'client_phone');
    expect($options[0])->toBe(['UY', 'Uruguay (+598)', true])
        ->and(array_filter($options, fn (array $option): bool => $option[0] === 'AR'))->toHaveCount(1);

    config(['nexo.phone_country' => 'ZZ']);
    expect(countryOptionsOf(bookingFormHtml(), 'client_phone')[0])->toBe(['AR', 'Argentina (+54)', true]);

    $read = function (?string $value): string {
        if ($value === null) {
            putenv('NEXO_PHONE_COUNTRY');
            unset($_ENV['NEXO_PHONE_COUNTRY'], $_SERVER['NEXO_PHONE_COUNTRY']);
        } else {
            putenv("NEXO_PHONE_COUNTRY={$value}");
            $_ENV['NEXO_PHONE_COUNTRY'] = $_SERVER['NEXO_PHONE_COUNTRY'] = $value;
        }

        return (require config_path('nexo.php'))['phone_country'];
    };

    try {
        expect($read(null))->toBe('AR')
            ->and($read('uy'))->toBe('UY');
    } finally {
        $read(null);
    }
});

it('names the same countries in en, es and pt, every one of them a country libphonenumber reads', function (): void {
    $supported = PhoneNumberUtil::getInstance()->getSupportedRegions();
    $lists = [];

    foreach (['en', 'es', 'pt'] as $locale) {
        $lists[$locale] = require lang_path("{$locale}/countries.php");
    }

    $codes = array_keys($lists['en']);
    sort($codes);

    foreach ($lists as $locale => $list) {
        $keys = array_keys($list);
        sort($keys);

        expect($keys)->toBe($codes, "[{$locale}] names other countries than en.")
            ->and(array_values(array_diff($keys, $supported)))->toBe([], "[{$locale}] lists a country libphonenumber cannot read.")
            ->and(array_filter($list, fn (string $name, string $code): bool => $name === '' || $name === $code, ARRAY_FILTER_USE_BOTH))
            ->toBe([], "[{$locale}] has a country without a name.");
    }

    expect([$lists['en']['BR'], $lists['es']['BR'], $lists['pt']['BR']])->toBe(['Brazil', 'Brasil', 'Brasil']);
});
