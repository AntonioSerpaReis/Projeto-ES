<?php

namespace Tests\Feature\Orcamento;

use App\Contracts\LlmClient;
use App\Models\CartItem;
use App\Models\Equipment;
use App\Models\User;
use App\Services\Orcamento\AssistenteOrcamentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeLlmClient;
use Tests\TestCase;

/**
 * POST /api/v1/assistente-ia/conversas e /adicionar-carrinho (orcamentoiaopenapi_1.yaml).
 * O LLM é sempre falso: aqui testam-se os guardrails do servidor.
 */
class AssistenteApiTest extends TestCase
{
    use RefreshDatabase;

    private const PACKAGE_FIELDS = [
        'tags', 'start_date', 'end_date', 'items', 'subtotal_estimated', 'deposit_estimated', 'vat_23',
        'total_estimated', 'within_budget', 'note',
    ];

    private FakeLlmClient $llm;

    private Equipment $speaker;

    private Equipment $mixer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->llm = new FakeLlmClient;
        $this->app->instance(LlmClient::class, $this->llm);

        $this->speaker = Equipment::factory()->create(['name' => 'Coluna Line Array 2000W', 'daily_rate' => 120, 'security_deposit' => 150, 'stock_total' => 6]);
        $this->mixer = Equipment::factory()->create(['name' => 'Mesa de Mistura Digital', 'daily_rate' => 95, 'security_deposit' => 100, 'stock_total' => 1]);
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /** Proposta do LLM: 4 colunas + 1 mesa, 2 dias. */
    private function proposal(array $overrides = []): array
    {
        return array_replace([
            'data_inicio' => $this->day(10),
            'data_fim' => $this->day(11), // 2 dias (10 e 11)
            'itens' => [
                ['id_equipamento' => $this->speaker->id, 'quantidade' => 4],
                ['id_equipamento' => $this->mixer->id, 'quantidade' => 1],
            ],
            'etiquetas' => ['Concerto', '300 pessoas', 'Exterior'],
            'nota' => 'Quatro colunas garantem cobertura uniforme.',
            'mensagem' => 'Com base nisso, recomendo este conjunto.',
        ], $overrides);
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Olá'])->assertUnauthorized();
        $this->postJson('/api/v1/assistente-ia/adicionar-carrinho', ['package_items' => []])->assertUnauthorized();
    }

    public function test_asks_for_more_information_without_a_package(): void
    {
        $this->llm->replyText('Que tipo de evento é e para quantas pessoas?');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Preciso de equipamento.'])
            ->assertOk()
            ->assertExactJson([
                'ai_response_message' => 'Que tipo de evento é e para quantas pessoas?',
                'suggested_package' => null,
            ]);
    }

    public function test_valid_proposal_returns_package_with_server_prices(): void
    {
        $this->llm->callTool('propor_pacote', $this->proposal());

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Concerto para 300 pessoas.'])
            ->assertOk()
            ->assertJsonStructure(['ai_response_message', 'suggested_package' => self::PACKAGE_FIELDS]);

        // 2 dias: colunas 120 × 2 × 4 = 960; mesa 95 × 2 × 1 = 190
        $response->assertJsonPath('ai_response_message', 'Com base nisso, recomendo este conjunto.')
            ->assertJsonPath('suggested_package.items.0.equipment_name', 'Coluna Line Array 2000W')
            ->assertJsonPath('suggested_package.items.0.line_total', 960)
            ->assertJsonPath('suggested_package.items.1.line_total', 190)
            ->assertJsonPath('suggested_package.items.0.available', true)
            ->assertJsonPath('suggested_package.subtotal_estimated', 1150)
            ->assertJsonPath('suggested_package.deposit_estimated', 700) // 150 × 4 + 100
            ->assertJsonPath('suggested_package.vat_23', 264.5)
            ->assertJsonPath('suggested_package.total_estimated', 1414.5) // sem a caução
            ->assertJsonPath('suggested_package.within_budget', null)
            ->assertJsonPath('suggested_package.tags', ['Concerto', '300 pessoas', 'Exterior'])
            ->assertJsonPath('suggested_package.note', 'Quatro colunas garantem cobertura uniforme.');

        $this->assertCount(1, $this->llm->requests); // a frase vem com a proposta: uma só chamada
    }

    public function test_catalog_and_context_go_to_the_llm_but_never_personal_data(): void
    {
        $user = User::factory()->create(['name' => 'João Silva', 'email' => 'joao.silva@exemplo.pt', 'nif' => '501964843']);
        $this->llm->replyText('Para quantas pessoas?');

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/conversas', [
            'message' => 'Liga-me para +351 912 345 678 ou escreve para outro@mail.pt. Orçamento 1.500,50 €.',
            'history' => [['role' => 'assistant', 'content' => AssistenteOrcamentoService::GREETING]],
            'budget' => 1500,
        ])->assertOk();

        $sent = $this->llm->sentText();
        $this->assertStringContainsString('Coluna Line Array 2000W', $sent); // catálogo no contexto
        $this->assertStringContainsString('1.500,00 €', $sent);              // orçamento no contexto
        $this->assertStringContainsString('1.500,50', $sent);                 // valores não são apagados
        foreach (['João Silva', 'joao.silva@exemplo.pt', '501964843', '912 345 678', 'outro@mail.pt'] as $personal) {
            $this->assertStringNotContainsString($personal, $sent);
        }

        // a saudação do assistente não pode ser a primeira mensagem enviada
        $this->assertSame('user', $this->llm->requests[0]['messages'][0]['role']);
    }

    public function test_invented_or_inactive_equipment_is_rejected_and_the_llm_corrects(): void
    {
        $inactive = Equipment::factory()->create(['is_active' => false]);
        $this->llm
            ->callTool('propor_pacote', $this->proposal(['itens' => [['id_equipamento' => 99999, 'quantidade' => 1], ['id_equipamento' => $inactive->id, 'quantidade' => 1]]]))
            ->replyText('Esse equipamento não existe. Queres que procure outro?');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Quero o equipamento 99999.'])
            ->assertOk()
            ->assertJsonPath('suggested_package', null);

        $error = $this->llm->toolResultsIn(1)[0]['response']['erro'];
        $this->assertStringContainsString('99999 não existe', $error);
        $this->assertStringContainsString("{$inactive->id} não existe", $error);
    }

    public function test_quantity_above_free_stock_is_rejected(): void
    {
        $this->llm
            ->callTool('propor_pacote', $this->proposal(['itens' => [['id_equipamento' => $this->mixer->id, 'quantidade' => 3]]]))
            ->callTool('propor_pacote', $this->proposal(['itens' => [['id_equipamento' => $this->mixer->id, 'quantidade' => 1]]]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Três mesas.'])
            ->assertOk()
            ->assertJsonPath('suggested_package.items.0.quantity', 1);

        $this->assertStringContainsString('só há 1 unidade(s) livre(s)', $this->llm->toolResultsIn(1)[0]['response']['erro']);
    }

    public function test_budget_is_enforced_by_the_server(): void
    {
        // custo com IVA = 1150 × 1,23 = 1414,50 (a caução não conta)
        $this->llm
            ->callTool('propor_pacote', $this->proposal())
            ->callTool('propor_pacote', $this->proposal(['itens' => [['id_equipamento' => $this->speaker->id, 'quantidade' => 2]]]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Tenho 1000 €.', 'budget' => 1000])
            ->assertOk()
            ->assertJsonPath('suggested_package.within_budget', true)
            ->assertJsonPath('suggested_package.subtotal_estimated', 480);

        $this->assertStringContainsString('1.414,50 €', $this->llm->toolResultsIn(1)[0]['response']['erro']);
    }

    public function test_search_and_availability_tools_use_the_catalog(): void
    {
        $this->llm
            ->callTool('pesquisar_equipamentos', ['texto' => 'Coluna', 'data_inicio' => $this->day(10), 'data_fim' => $this->day(12)])
            ->callTool('verificar_disponibilidade', ['ids_equipamento' => [$this->mixer->id], 'data_inicio' => $this->day(10), 'data_fim' => $this->day(12)])
            ->replyText('Há 6 colunas livres.');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Têm colunas?'])
            ->assertOk()
            ->assertJsonPath('ai_response_message', 'Há 6 colunas livres.');

        $search = $this->llm->toolResultsIn(1)[0]['response'];
        $this->assertSame(1, $search['total']);
        $this->assertSame('Coluna Line Array 2000W', $search['equipamentos'][0]['nome']);
        $this->assertSame(6, $search['equipamentos'][0]['livres_nas_datas']);

        $this->assertSame(1, $this->llm->toolResultsIn(2)[0]['response']['disponibilidade'][0]['livres']);
    }

    public function test_past_dates_are_rejected_by_the_tools(): void
    {
        $this->llm
            ->callTool('propor_pacote', $this->proposal(['data_inicio' => now()->subDay()->toDateString()]))
            ->replyText('Que datas preferes?');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Ontem.'])
            ->assertOk()
            ->assertJsonPath('suggested_package', null);

        $this->assertStringContainsString('Datas inválidas', $this->llm->toolResultsIn(1)[0]['response']['erro']);
    }

    public function test_stops_after_the_maximum_tool_steps(): void
    {
        config(['llm.max_tool_steps' => 2]);
        $this->llm->callTool('pesquisar_equipamentos', [])->callTool('pesquisar_equipamentos', []);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Mostra tudo.'])
            ->assertOk()
            ->assertJsonPath('suggested_package', null)
            ->assertJsonPath('ai_response_message', 'Não consegui preparar uma sugestão desta vez. Podes dar-me mais detalhes sobre o evento?');

        $this->assertCount(2, $this->llm->requests);
    }

    public function test_llm_down_returns_503(): void
    {
        $this->llm->fail();

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Olá'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'O assistente está indisponível neste momento. Tenta dentro de momentos ou explora o catálogo.');
    }

    public function test_conversation_validation(): void
    {
        $user = User::factory()->create();
        $tooLong = array_fill(0, 21, ['role' => 'user', 'content' => 'x']);

        foreach ([
            [[], 'message'],
            [['message' => str_repeat('a', 2001)], 'message'],
            [['message' => 'Olá', 'history' => $tooLong], 'history'],
            [['message' => 'Olá', 'history' => [['role' => 'system', 'content' => 'x']]], 'history.0.role'],
            [['message' => 'Olá', 'start_date' => $this->day(5), 'end_date' => $this->day(2)], 'end_date'],
            [['message' => 'Olá', 'start_date' => now()->subDay()->toDateString()], 'start_date'],
            [['message' => 'Olá', 'budget' => 0], 'budget'],
        ] as [$payload, $field]) {
            $this->actingAs($user)->postJson('/api/v1/assistente-ia/conversas', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertSame([], $this->llm->requests);
    }

    public function test_conversation_is_rate_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            $this->llm->replyText('Ok.');
        }

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user)->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Olá'])->assertOk();
        }

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/conversas', ['message' => 'Olá'])->assertStatus(429);
    }

    public function test_adds_the_package_to_the_cart(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/adicionar-carrinho', [
            'package_items' => [
                ['equipment_id' => $this->speaker->id, 'quantity' => 4, 'start_date' => $this->day(10), 'end_date' => $this->day(12)],
                ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'start_date' => $this->day(10), 'end_date' => $this->day(12)],
            ],
        ])->assertCreated()->assertExactJson([
            'message' => 'Pacote adicionado ao carrinho com sucesso.',
            'cart_total_items' => 2,
        ]);

        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id, 'equipment_id' => $this->speaker->id, 'quantity' => 4]);
    }

    public function test_package_without_stock_adds_nothing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/adicionar-carrinho', [
            'package_items' => [
                ['equipment_id' => $this->speaker->id, 'quantity' => 2, 'start_date' => $this->day(10), 'end_date' => $this->day(12)],
                ['equipment_id' => $this->mixer->id, 'quantity' => 5, 'start_date' => $this->day(10), 'end_date' => $this->day(12)],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->assertSame(0, CartItem::query()->where('user_id', $user->id)->count()); // tudo ou nada
    }

    public function test_add_to_cart_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/adicionar-carrinho', ['package_items' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('package_items');

        $this->actingAs($user)->postJson('/api/v1/assistente-ia/adicionar-carrinho', [
            'package_items' => [['equipment_id' => 99999, 'quantity' => 0, 'start_date' => $this->day(5), 'end_date' => $this->day(2)]],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'package_items.0.equipment_id', 'package_items.0.quantity', 'package_items.0.end_date',
        ]);
    }
}
