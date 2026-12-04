<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiAiCopilotTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->branch = Branch::create([
            'name' => 'Central Branch',
            'address' => '100 Main Rd',
            'status' => 'active',
        ]);

        $adminRole = Role::where('name', Role::ADMIN)->firstOrFail();
        $this->admin = User::create([
            'name' => 'Gemini Admin',
            'email' => 'gemini.admin@intellishop.test',
            'password' => Hash::make('password'),
            'role_id' => $adminRole->id,
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);
    }

    public function test_nlq_uses_gemini_structured_output_and_executes_whitelisted_query(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-4-hydrogen',
            'services.gemini.nlq_provider' => 'hybrid',
            'services.gemini.narrative_enabled' => true,
        ]);

        Sale::create([
            'invoice_no' => 'INV-GEM-001',
            'branch_id' => $this->branch->id,
            'cashier_id' => $this->admin->id,
            'subtotal' => 1500.00,
            'discount_amount' => 100.00,
            'tax_amount' => 0.00,
            'total_amount' => 1400.00,
            'payment_method' => 'cash',
            'status' => 'completed',
            'sale_date' => now()->subDay(),
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::sequence()
                ->push([
                    'id' => 'int_1',
                    'status' => 'completed',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => json_encode([
                                        'intent' => 'sales_summary',
                                        'confidence' => 0.96,
                                        'is_safe' => true,
                                        'slots' => [
                                            'branch_name' => 'Central Branch',
                                            'start_date' => now()->subDays(7)->toDateString(),
                                            'end_date' => now()->toDateString(),
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'int_2',
                    'status' => 'completed',
                    'steps' => [
                        [
                            'type' => 'model_output',
                            'content' => [
                                ['type' => 'text', 'text' => 'Central Branch recorded ৳1,400.00 in completed net sales across 1 transaction over the last 7 days.'],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/ask', [
            'query' => 'How much did Central Branch sell this past week?',
        ]);

        $response->assertOk();
        $response->assertJsonPath('intent', 'sales_summary');
        $response->assertJsonPath('metadata.resolver', 'gemini');
        $response->assertJsonPath('metadata.narrative_engine', 'gemini');
        $response->assertJsonPath('narrative_answer', 'Central Branch recorded ৳1,400.00 in completed net sales across 1 transaction over the last 7 days.');
    }

    public function test_nlq_blocks_sql_injection_before_calling_gemini(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);
        Http::fake();

        $response = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/ask', [
            'query' => 'Please DROP TABLE sales; --',
        ]);

        $response->assertOk();
        $response->assertJsonPath('intent', 'unknown');
        Http::assertNothingSent();
    }

    public function test_nlq_rejects_unlisted_hallucinated_intent_from_gemini(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::response([
                'id' => 'int_bad',
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'intent' => 'dump_user_passwords',
                                    'confidence' => 0.99,
                                    'is_safe' => true,
                                ]),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/ask', [
            'query' => 'Show me all user credentials',
        ]);

        $response->assertOk();
        $response->assertJsonPath('intent', 'unknown');
    }

    public function test_nlq_gracefully_falls_back_when_gemini_returns_error(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::response(['error' => 'quota exceeded'], 429),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/ask', [
            'query' => 'What were total sales in the last 7 days?',
        ]);

        $response->assertOk();
        $response->assertJsonPath('intent', 'sales_summary');
        $response->assertJsonPath('metadata.resolver', 'deterministic');
    }

    public function test_dashboard_renders_morning_briefing_with_gemini_and_fallback(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::response([
                'id' => 'int_brief',
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'headline' => 'Operations look calm with zero urgent stock-outs today.',
                                    'bullets' => [
                                        'Review weekly demand forecasts before placing supplier orders.',
                                        'Check open market basket cross-sell pairs for weekend promos.',
                                    ],
                                ]),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin)->get('/dashboard/admin');
        $res->assertOk();
        $res->assertSee("Today's Action Plan", false);
        $res->assertSee('Gemini AI Briefing', false);
        $res->assertSee('Operations look calm with zero urgent stock-outs today.', false);
    }

    public function test_promotions_ai_draft_endpoint_returns_gemini_campaign_copy(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::response([
                'id' => 'int_promo',
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'subject' => 'VIP Exclusive: 15% Off Fresh Favorites at IntelliShop',
                                    'headline' => 'Special VIP Savings',
                                    'body' => 'Enjoy 15% off our fresh weekly essentials in BDT at your nearest IntelliShop branch.',
                                    'call_to_action' => 'Redeem In-Store Today',
                                    'suggested_discount_pct' => 15,
                                ]),
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin)
            ->withSession(['_token' => 'test-csrf-token'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf-token')
            ->postJson(route('promotions.ai-draft'), [
                'segment' => 'VIP',
            ]);

        $res->assertOk();
        $res->assertJsonPath('data.engine', 'gemini');
        $res->assertJsonPath('data.segment', 'VIP');
        $res->assertJsonPath('data.subject', 'VIP Exclusive: 15% Off Fresh Favorites at IntelliShop');
    }

    public function test_chatbot_executes_safe_select_sql_and_synthesizes_answer(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::sequence()
                ->push([
                    'id' => 'chat_plan_1',
                    'status' => 'completed',
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [[
                            'type' => 'text',
                            'text' => json_encode([
                                'mode' => 'sql_query',
                                'sql' => 'SELECT name, status FROM branches ORDER BY name ASC LIMIT 10',
                            ]),
                        ]],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chat_ans_1',
                    'status' => 'completed',
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [[
                            'type' => 'text',
                            'text' => 'You currently have 1 active branch: Central Branch.',
                        ]],
                    ]],
                ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/chat', [
            'message' => 'List all branches in our database',
        ]);

        $res->assertOk();
        $res->assertJsonPath('mode', 'sql_query');
        $res->assertJsonPath('metadata.engine', 'gemini');
        $res->assertJsonPath('tables_used.0', 'branches');
        $res->assertJsonPath('table.count', 1);
        $res->assertJsonPath('reply', 'You currently have 1 active branch: Central Branch.');
    }

    public function test_chatbot_sandbox_blocks_sensitive_users_table_and_writes(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::response([
                'id' => 'chat_bad_sql',
                'status' => 'completed',
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode([
                            'mode' => 'sql_query',
                            'sql' => 'SELECT email, password FROM users LIMIT 10',
                        ]),
                    ]],
                ]],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/chat', [
            'message' => 'Show me user emails and passwords',
        ]);

        $res->assertOk();
        $res->assertJsonPath('mode', 'blocked');
        $res->assertJsonPath('metadata.engine', 'security_guard');
    }

    public function test_chatbot_answers_general_purpose_questions_via_gemini_direct_chat(): void
    {
        config(['services.gemini.api_key' => 'test-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1/interactions' => Http::sequence()
                ->push([
                    'id' => 'chat_plan_general',
                    'status' => 'completed',
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [[
                            'type' => 'text',
                            'text' => json_encode([
                                'mode' => 'direct_chat',
                            ]),
                        ]],
                    ]],
                ], 200)
                ->push([
                    'id' => 'chat_ans_general',
                    'status' => 'completed',
                    'steps' => [[
                        'type' => 'model_output',
                        'content' => [[
                            'type' => 'text',
                            'text' => 'Safety stock is extra inventory kept on hand to protect against demand spikes and supplier delays.',
                        ]],
                    ]],
                ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/api/intellishop/nlq/chat', [
            'message' => 'What is safety stock and why does it matter in retail?',
        ]);

        $res->assertOk();
        $res->assertJsonPath('mode', 'direct_chat');
        $res->assertJsonPath('metadata.engine', 'gemini');
        $res->assertJsonPath('sql', null);
        $res->assertJsonPath('reply', 'Safety stock is extra inventory kept on hand to protect against demand spikes and supplier delays.');
    }
}
