<?php

namespace Tests\Feature\Utilizadores;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Auth0CallbackErrorTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Não foi possível iniciar sessão. Tenta novamente.';

    public function test_auth0_error_on_callback_redirects_home_with_message_instead_of_500(): void
    {
        $this->get('/callback?'.http_build_query([
            'error' => 'invalid_request',
            'error_description' => 'Client "abc" is not authorized to access resource server "https://api.splendidmotivation.pt".',
            'state' => 'qualquer',
        ]))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', self::MESSAGE);
    }

    public function test_cancelled_login_redirects_home_with_message(): void
    {
        $this->get('/callback?error=access_denied&error_description=User%20cancelled&state=x')
            ->assertRedirect(route('home'));
    }

    public function test_flash_error_is_shared_with_inertia(): void
    {
        $this->withSession(['error' => self::MESSAGE])
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash.error', self::MESSAGE)
                ->where('flash.success', null));
    }

    public function test_other_routes_keep_normal_error_handling(): void
    {
        $this->get('/pagina-que-nao-existe')->assertNotFound();
    }
}
