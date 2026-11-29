<?php

namespace Tests\Feature\Utilizadores;

use App\Models\User;
use App\Rules\Nif;
use Auth0\Laravel\Entities\CredentialEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompletarPerfilTest extends TestCase
{
    use RefreshDatabase;

    private function incompleteUser(): User
    {
        return User::factory()->create(['nif' => null, 'phone' => null, 'terms_accepted_at' => null]);
    }

    public function test_incomplete_profile_is_redirected_to_completar_perfil(): void
    {
        $this->actingAs($this->incompleteUser())
            ->get('/')
            ->assertRedirect(route('completar-perfil'));
    }

    public function test_complete_profile_is_not_redirected(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertOk();
    }

    public function test_guest_is_not_redirected_and_must_log_in_to_complete_profile(): void
    {
        $this->get('/')->assertOk();
        $this->get('/completar-perfil')->assertRedirect(route('login'));
    }

    public function test_page_renders_with_profile_props(): void
    {
        $user = $this->incompleteUser();

        $this->actingAs($user)
            ->get('/completar-perfil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cliente/CompletarPerfil')
                ->where('profile.name', $user->name)
                ->where('profile.email', $user->email)
                ->where('profile.nif', null));
    }

    public function test_page_redirects_home_when_profile_already_complete(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/completar-perfil')
            ->assertRedirect(route('home'));
    }

    public function test_profile_is_completed_with_normalized_values(): void
    {
        $user = $this->incompleteUser();

        $this->actingAs($user)
            ->post('/completar-perfil', ['nif' => '123 456 789', 'phone' => '912 345 678', 'terms' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $user->refresh();
        $this->assertSame('123456789', $user->nif);
        $this->assertSame('+351912345678', $user->phone);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertTrue($user->hasCompletedProfile());
    }

    public function test_home_opens_right_after_completing_profile(): void
    {
        // Sessão real do Auth0 (sem actingAs): o utilizador é lido da sessão em cada pedido,
        // passando pela cache de 5 s do SDK, e os guards são esquecidos entre pedidos.
        // A cache guarda uma cópia (como a cache "database" em local), não o próprio objeto.
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');

        $user = $this->incompleteUser();
        auth()->guard('web')->login(CredentialEntity::create(user: $user, idToken: 'id-token'));
        $this->withSession(session()->all());

        // Este pedido deixa na cache do SDK o utilizador ainda sem NIF.
        auth()->forgetGuards();
        $this->get('/')->assertRedirect(route('completar-perfil'));

        auth()->forgetGuards();
        $this->post('/completar-perfil', ['nif' => '123456789', 'phone' => '912345678', 'terms' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        // Logo a seguir (sem esperar que a cache expire) já não volta para /completar-perfil.
        auth()->forgetGuards();
        $this->get('/')->assertOk();
    }

    public function test_validation_errors_are_in_portuguese(): void
    {
        $this->actingAs($this->incompleteUser())
            ->post('/completar-perfil', ['nif' => '123456780', 'phone' => 'abc'])
            ->assertSessionHasErrors([
                'nif' => 'O NIF não é válido. Confirma os algarismos.',
                'phone' => 'O telemóvel não é um número válido para o país escolhido.',
                'terms' => 'Tens de aceitar os Termos e Condições e a Política de Privacidade.',
            ]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function telemoveisDeOutrosPaises(): array
    {
        return [
            'Reino Unido' => ['+44 7400 123456', '+447400123456'],
            'Espanha' => ['+34 612 345 678', '+34612345678'],
            'Brasil' => ['+55 11 91234-5678', '+5511912345678'],
            'EUA' => ['+1 (201) 555-0123', '+12015550123'],
            'com 00 em vez de +' => ['0044 7400 123456', '+447400123456'],
        ];
    }

    #[DataProvider('telemoveisDeOutrosPaises')]
    public function test_phone_from_other_countries_is_accepted_in_e164(string $phone, string $expected): void
    {
        $user = $this->incompleteUser();

        $this->actingAs($user)
            ->post('/completar-perfil', ['nif' => '123456789', 'phone' => $phone, 'terms' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame($expected, $user->fresh()->phone);
    }

    public function test_phone_invalid_for_its_country_is_rejected(): void
    {
        // +351 com 8 algarismos e +44 com poucos algarismos não são números válidos.
        foreach (['+351 912 345 67', '+44 123'] as $phone) {
            $this->actingAs($this->incompleteUser())
                ->post('/completar-perfil', ['nif' => '123456789', 'phone' => $phone, 'terms' => '1'])
                ->assertSessionHasErrors(['phone' => 'O telemóvel não é um número válido para o país escolhido.']);
        }
    }

    public function test_nif_and_phone_must_be_unique(): void
    {
        User::factory()->create(['nif' => '123456789', 'phone' => '+351912345678']);

        $this->actingAs($this->incompleteUser())
            ->post('/completar-perfil', ['nif' => '123456789', 'phone' => '+351 912 345 678', 'terms' => '1'])
            ->assertSessionHasErrors([
                'nif' => 'Este NIF já está a ser usado.',
                'phone' => 'Este telemóvel já está a ser usado.',
            ]);
    }

    public function test_json_requests_are_not_redirected(): void
    {
        $this->actingAs($this->incompleteUser())
            ->getJson('/')
            ->assertOk();
    }

    public function test_nif_checksum(): void
    {
        $this->assertTrue(Nif::isValid('123456789'));
        $this->assertTrue(Nif::isValid('999999990'));
        $this->assertFalse(Nif::isValid('123456780'));
        $this->assertFalse(Nif::isValid('12345678'));
        $this->assertFalse(Nif::isValid('12345678a'));
        // NIFs reais de empresas
        $this->assertTrue(Nif::isValid('500100144'));
        $this->assertTrue(Nif::isValid('504615947'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nifsEscritosDeOutraForma(): array
    {
        return [
            'com pontos' => ['123.456.789'],
            'com prefixo PT' => ['PT 123456789'],
            'com prefixo PT e espaços' => ['PT 123 456 789'],
            'espaços não separáveis (copiado de um PDF)' => ["123\u{00A0}456\u{00A0}789"],
            'espaços finos' => ["123\u{2009}456\u{2009}789"],
            'com hífenes' => ['123-456-789'],
        ];
    }

    #[DataProvider('nifsEscritosDeOutraForma')]
    public function test_nif_is_accepted_however_it_is_written(string $nif): void
    {
        $user = $this->incompleteUser();

        $this->actingAs($user)
            ->post('/completar-perfil', ['nif' => $nif, 'phone' => '912345678', 'terms' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('123456789', $user->fresh()->nif);
    }

    public function test_nif_with_wrong_number_of_digits_has_specific_message(): void
    {
        $this->actingAs($this->incompleteUser())
            ->post('/completar-perfil', ['nif' => '1234567', 'phone' => '912345678', 'terms' => '1'])
            ->assertSessionHasErrors(['nif' => 'O NIF tem de ter 9 dígitos.']);
    }
}
