<?php

namespace Tests\Feature;

use App\Models\AiPromptSetting;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AIContentService;
use App\Services\AI\AiPromptResolver;
use App\Services\AI\GeminiService;
use App\Services\AI\PromptComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Opciones configurables de prompts de IA: jerarquía usuario → empresa →
 * defaults, guardado disperso, panel /settings/prompts, permisos, vista
 * previa y overrides opcionales por generación.
 */
class AiPromptSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('generate ai');
    }

    private function row(string $action, string $ownerType, int $ownerId): ?AiPromptSetting
    {
        return AiPromptSetting::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $this->org->id)
            ->where('action', $action)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->first();
    }

    public function test_options_resolve_personal_over_company_over_defaults_with_sparse_storage(): void
    {
        $resolver = app(AiPromptResolver::class);
        $profileDefaults = $resolver->defaultsFor(AiPromptSetting::ACTION_PROFILE);

        $resolver->save(
            AiPromptSetting::ACTION_PROFILE,
            AiPromptResolver::SCOPE_COMPANY,
            $this->org->id,
            array_merge($profileDefaults, [
                'nicho' => 'Turismo rural',
                'tono' => 'Empresa tono',
            ]),
            'Instruccion empresa',
            $this->admin
        );

        $companyRow = $this->row(AiPromptSetting::ACTION_PROFILE, AiPromptSetting::OWNER_ORGANIZATION, 0);
        $this->assertNotNull($companyRow);
        $this->assertSame(['nicho' => 'Turismo rural', 'tono' => 'Empresa tono'], $companyRow->options);

        // El formulario personal envía los valores efectivos; solo se guarda
        // lo que difiere de lo heredado de la empresa.
        $userProfile = array_merge(
            $resolver->resolve(AiPromptSetting::ACTION_PROFILE, $this->employee, $this->org->id),
            ['nicho' => 'Mi nicho personal']
        );

        $resolver->save(
            AiPromptSetting::ACTION_PROFILE,
            AiPromptResolver::SCOPE_USER,
            $this->org->id,
            $userProfile,
            'Instruccion personal',
            $this->employee
        );

        $userRow = $this->row(AiPromptSetting::ACTION_PROFILE, AiPromptSetting::OWNER_USER, $this->employee->id);
        $this->assertNotNull($userRow);
        $this->assertSame(['nicho' => 'Mi nicho personal'], $userRow->options);

        $resolver->save(
            AiPromptSetting::ACTION_SCRIPT,
            AiPromptResolver::SCOPE_COMPANY,
            $this->org->id,
            ['duracion_segundos' => 45],
            null,
            $this->admin
        );
        $resolver->save(
            AiPromptSetting::ACTION_SCRIPT,
            AiPromptResolver::SCOPE_USER,
            $this->org->id,
            ['duracion_segundos' => 30],
            null,
            $this->employee
        );

        $employeeOptions = $resolver->resolve(AiPromptSetting::ACTION_SCRIPT, $this->employee, $this->org->id);
        $this->assertSame(30, $employeeOptions['duracion_segundos']);
        $this->assertSame('Mi nicho personal', $employeeOptions['nicho']);
        $this->assertSame('auto', $employeeOptions['tipo_hook']);
        $this->assertSame($profileDefaults['audiencia'], $employeeOptions['audiencia']);

        $adminOptions = $resolver->resolve(AiPromptSetting::ACTION_SCRIPT, $this->admin, $this->org->id);
        $this->assertSame(45, $adminOptions['duracion_segundos']);
        $this->assertSame('Turismo rural', $adminOptions['nicho']);
        $this->assertSame('Empresa tono', $adminOptions['tono']);

        $overrideOptions = $resolver->resolve(AiPromptSetting::ACTION_SCRIPT, $this->employee, $this->org->id, [
            'duracion_segundos' => 50,
            'nicho' => 'Nicho override',
        ]);
        $this->assertSame(50, $overrideOptions['duracion_segundos']);
        $this->assertSame('Nicho override', $overrideOptions['nicho']);

        $this->assertSame(
            "Instruccion empresa\n\nInstruccion personal",
            $resolver->extraInstructions(AiPromptSetting::ACTION_SCRIPT, $this->employee, $this->org->id)
        );
    }

    public function test_saving_without_overrides_does_not_leave_an_empty_row(): void
    {
        $resolver = app(AiPromptResolver::class);
        $defaults = $resolver->defaultsFor(AiPromptSetting::ACTION_PROFILE);

        $resolver->save(
            AiPromptSetting::ACTION_PROFILE,
            AiPromptResolver::SCOPE_COMPANY,
            $this->org->id,
            $defaults,
            null,
            $this->admin
        );

        $this->assertNull($this->row(AiPromptSetting::ACTION_PROFILE, AiPromptSetting::OWNER_ORGANIZATION, 0));
    }

    public function test_prompt_preview_uses_unsaved_options_and_places_extra_instructions_before_output_format(): void
    {
        $response = $this->actingAs($this->employee)->postJson('/settings/prompts/preview', [
            'action' => AiPromptSetting::ACTION_SCRIPT,
            'scope' => AiPromptResolver::SCOPE_USER,
            'options' => [
                'duracion_segundos' => 45,
                'tipo_hook' => 'curiosidad',
            ],
            'extra_instructions' => 'Menciona siempre el nombre de la agencia.',
        ]);

        $response->assertOk();
        $prompt = $response->json('prompt');

        $this->assertStringContainsString('45 segundos', $prompt);
        $this->assertStringContainsString('TIPO DE HOOK OBLIGATORIO: Curiosidad', $prompt);
        $this->assertStringContainsString('Menciona siempre el nombre de la agencia.', $prompt);

        $extraPos = strpos($prompt, 'Menciona siempre el nombre de la agencia.');
        $formatPos = strpos($prompt, 'REGLAS OBLIGATORIAS DE SALIDA:');
        $this->assertNotFalse($extraPos);
        $this->assertNotFalse($formatPos);
        $this->assertLessThan($formatPos, $extraPos);

        $titles = $this->actingAs($this->employee)->postJson('/settings/prompts/preview', [
            'action' => AiPromptSetting::ACTION_TITLES,
            'scope' => AiPromptResolver::SCOPE_USER,
            'options' => [
                'cantidad' => 3,
                'estilo' => 'curiosidad',
            ],
            'extra_instructions' => '',
        ])->assertOk()->json('prompt');

        $this->assertStringContainsString('genera 3 titulos', $titles);
        $this->assertStringContainsString('Estilo predominante: Curiosidad', $titles);
        $this->assertStringNotContainsString('thumbnail', strtolower($titles));
    }

    public function test_titles_prompt_never_asks_for_thumbnails(): void
    {
        $prompt = app(PromptComposer::class)->titlesPrompt('Un guion de prueba', 'Titulo actual', [
            'cantidad' => 4,
            'estilo' => 'pregunta',
            'nicho' => 'Turismo rural',
        ]);

        $this->assertStringContainsString('Turismo rural', $prompt);
        $this->assertStringContainsString('genera 4 titulos', $prompt);
        $this->assertStringContainsString('Titulo actual', $prompt);
        $this->assertStringNotContainsString('thumbnail', strtolower($prompt));
    }

    public function test_copy_prompt_uses_reference_structure_and_profile_context(): void
    {
        $composer = app(PromptComposer::class);

        $prompt = $composer->copyPrompt('Un guion sobre el Circuito 1 de Machu Picchu.', [
            'max_titulo' => 55,
            'cantidad_hashtags' => 12,
            'cantidad_tags' => 20,
            'cta_url' => 'https://machupicchu.center',
            'cta_telefono' => '+51 932 222 271',
            'tono' => 'cercano y profesional',
            'palabras_clave' => 'Machu Picchu, Circuito 1',
        ]);

        $this->assertStringContainsString('YouTube SEO', $prompt);
        $this->assertStringContainsString('Un guion sobre el Circuito 1 de Machu Picchu.', $prompt);
        $this->assertStringContainsString('TONO: cercano y profesional', $prompt);
        $this->assertStringContainsString('maximo 55 caracteres', $prompt);
        $this->assertStringContainsString('entre 10 y 14 hashtags', $prompt);
        $this->assertStringContainsString('entre 18 y 22 etiquetas SEO', $prompt);
        $this->assertStringContainsString('https://machupicchu.center', $prompt);
        $this->assertStringContainsString('+51 932 222 271', $prompt);
        $this->assertStringContainsString('#Cusco, #MachuPicchu y #TurismoPerú', $prompt);
        $this->assertStringContainsString('Machu Picchu, Circuito 1', $prompt);
        $this->assertStringContainsString('NO inventes precios, horarios, servicios ni datos turisticos', $prompt);

        $withoutCta = $composer->copyPrompt('Un guion de prueba.', ['incluir_cta' => false]);

        $this->assertStringContainsString('Sin CTA', $withoutCta);
        $this->assertStringContainsString('escribe unicamente "Sin CTA"', $withoutCta);
        $this->assertStringNotContainsString('https://machupicchu.center', $withoutCta);
    }

    public function test_generate_copy_ensures_business_contacts_without_duplicating_them(): void
    {
        $this->mock(GeminiService::class, function ($mock) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->andReturn("TITULO\nCircuito 1 de Machu Picchu\n\nDESCRIPCION\nDescripcion de prueba.\n\nCTA\n🌎 ¿Estas planeando tu proximo viaje? Te ayudamos a organizarlo.\n\nHASHTAGS\n#cusco #machupicchu\n\nTAGS\ncusco, machu picchu");
        });

        $response = $this->actingAs($this->employee)
            ->postJson('/tasks/generate-copy', [
                'script' => str_repeat('guion de prueba ', 10),
            ])
            ->assertCreated();

        $cta = (string) $response->json('copy.cta');

        $this->assertStringContainsString('https://machupicchu.center', $cta);
        $this->assertSame(1, substr_count($cta, '+51 932 222 271'));
        $this->assertStringContainsString('📲 Escríbenos: +51 932 222 271', $cta);
    }

    public function test_prompt_panel_exposes_actions_and_scope_capabilities(): void
    {
        $resolver = app(AiPromptResolver::class);
        $resolver->save(
            AiPromptSetting::ACTION_PROFILE,
            AiPromptResolver::SCOPE_COMPANY,
            $this->org->id,
            ['nicho' => 'Turismo rural'],
            null,
            $this->admin
        );

        $manager = User::factory()->create(['organization_id' => $this->org->id]);
        $manager->assignRole('Employee');
        $manager->givePermissionTo('edit empresa');

        $noAccess = User::factory()->create(['organization_id' => $this->org->id]);
        $noAccess->assignRole('Employee');

        $this->actingAs($this->admin)
            ->get('/settings/prompts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Prompts')
                ->where('can_manage_company', true)
                ->where('can_manage_own', true)
                ->where('actions.profile.key', 'profile')
                ->where('actions.script.key', 'script')
                ->where('actions.copy.key', 'copy')
                ->where('actions.titles.key', 'titles')
                ->where('actions.phrases.key', 'phrases')
                ->has('actions.profile.definitions', 8)
                ->has('actions.script.definitions', 4)
                ->where('actions.profile.company.has_stored', true)
                ->where('actions.profile.company.stored.nicho', 'Turismo rural')
                ->where('actions.script.company.effective.nicho', 'Turismo rural'));

        $this->actingAs($this->employee)
            ->get('/settings/prompts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Prompts')
                ->where('can_manage_company', false)
                ->where('can_manage_own', true));

        $this->actingAs($manager)
            ->get('/settings/prompts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Prompts')
                ->where('can_manage_company', true)
                ->where('can_manage_own', false));

        $this->actingAs($noAccess)
            ->get('/settings/prompts')
            ->assertForbidden();
    }

    public function test_company_scope_requires_edit_empresa_and_personal_scope_requires_generate_ai(): void
    {
        $manager = User::factory()->create(['organization_id' => $this->org->id]);
        $manager->assignRole('Employee');
        $manager->givePermissionTo('edit empresa');

        $this->actingAs($this->employee)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['nicho' => 'No permitido'],
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'scope' => AiPromptResolver::SCOPE_USER,
                'options' => ['nicho' => 'No permitido'],
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['nicho' => 'Turismo rural'],
                'extra_instructions' => 'Empresa extra',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $companyRow = $this->row(AiPromptSetting::ACTION_PROFILE, AiPromptSetting::OWNER_ORGANIZATION, 0);
        $this->assertNotNull($companyRow);
        $this->assertSame(['nicho' => 'Turismo rural'], $companyRow->options);
        $this->assertSame('Empresa extra', $companyRow->extra_instructions);

        $this->actingAs($this->employee)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'scope' => AiPromptResolver::SCOPE_USER,
                'options' => ['tono' => 'Tono personal'],
                'extra_instructions' => 'Personal extra',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $userRow = $this->row(AiPromptSetting::ACTION_PROFILE, AiPromptSetting::OWNER_USER, $this->employee->id);
        $this->assertNotNull($userRow);
        $this->assertSame(['tono' => 'Tono personal'], $userRow->options);
        $this->assertSame('Personal extra', $userRow->extra_instructions);
    }

    public function test_invalid_options_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_SCRIPT,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['no_existe' => 'valor'],
            ])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->putJson('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_PROFILE,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['idioma' => 'fr'],
            ])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->putJson('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_SCRIPT,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['duracion_segundos' => 999],
            ])
            ->assertStatus(422);
    }

    public function test_update_is_sparse_preserves_extra_when_omitted_reset_deletes_and_audit_logs(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_COPY,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['max_titulo' => 72],
                'extra_instructions' => 'Usa siempre el nombre de la agencia.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $row = $this->row(AiPromptSetting::ACTION_COPY, AiPromptSetting::OWNER_ORGANIZATION, 0);
        $this->assertNotNull($row);
        $this->assertSame(['max_titulo' => 72], $row->options);
        $this->assertSame('Usa siempre el nombre de la agencia.', $row->extra_instructions);
        $this->assertSame($this->org->id, $row->organization_id);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => AiPromptSetting::class,
            'subject_id' => $row->id,
            'event' => 'created',
            'organization_id' => $this->org->id,
        ]);

        // Omitir extra_instructions conserva la instrucción existente.
        $this->actingAs($this->admin)
            ->put('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_COPY,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
                'options' => ['max_titulo' => 75],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $row->refresh();
        $this->assertSame(['max_titulo' => 75], $row->options);
        $this->assertSame('Usa siempre el nombre de la agencia.', $row->extra_instructions);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => AiPromptSetting::class,
            'subject_id' => $row->id,
            'event' => 'updated',
            'organization_id' => $this->org->id,
        ]);

        $this->actingAs($this->admin)
            ->delete('/settings/prompts', [
                'action' => AiPromptSetting::ACTION_COPY,
                'scope' => AiPromptResolver::SCOPE_COMPANY,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('ai_prompt_settings', ['id' => $row->id]);
    }

    public function test_generation_end_to_end_uses_personal_options_and_accepts_per_generation_overrides(): void
    {
        $resolver = app(AiPromptResolver::class);
        $resolver->save(AiPromptSetting::ACTION_PROFILE, AiPromptResolver::SCOPE_COMPANY, $this->org->id, [
            'nicho' => 'Turismo rural',
        ], null, $this->admin);
        $resolver->save(AiPromptSetting::ACTION_PROFILE, AiPromptResolver::SCOPE_USER, $this->org->id, [
            'nicho' => 'Mi nicho personal',
        ], null, $this->employee);
        $resolver->save(AiPromptSetting::ACTION_SCRIPT, AiPromptResolver::SCOPE_USER, $this->org->id, [
            'duracion_segundos' => 30,
        ], null, $this->employee);

        $captured = null;

        $this->mock(GeminiService::class, function ($mock) use (&$captured) {
            $mock->shouldReceive('generateContent')
                ->once()
                ->withArgs(function (string $prompt) use (&$captured) {
                    $captured = $prompt;

                    return true;
                })
                ->andReturn("Primera frase del guion.\nSegunda frase del guion.");
        });

        $this->actingAs($this->employee)
            ->postJson('/ai/generate', [
                'idea' => 'Idea de prueba',
                'options' => ['duracion_segundos' => 45, 'tipo_hook' => 'curiosidad'],
            ])
            ->assertCreated();

        $this->assertStringContainsString('Mi nicho personal', (string) $captured);
        $this->assertStringContainsString('45 segundos', (string) $captured);
        $this->assertStringContainsString('TIPO DE HOOK OBLIGATORIO: Curiosidad', (string) $captured);
        $this->assertStringNotContainsString('30 segundos', (string) $captured);
        $this->assertStringNotContainsString('Turismo rural', (string) $captured);
    }

    public function test_generation_endpoints_forward_sanitized_overrides(): void
    {
        $this->mock(AIContentService::class, function ($mock) {
            $mock->shouldReceive('generateTitles')
                ->once()
                ->withArgs(fn ($script, $title, $options) => $title === 'Actual'
                    && $options === ['cantidad' => 3, 'max_caracteres' => 50])
                ->andReturn(['Titulo uno', 'Titulo dos']);

            $mock->shouldReceive('generateCopy')
                ->once()
                ->withArgs(fn ($script, $options) => $options === ['incluir_cta' => false, 'emojis' => 'no'])
                ->andReturn([
                    'title' => 'Titulo',
                    'description' => 'Descripcion',
                    'cta' => '',
                    'hashtags' => '#uno #dos',
                    'tags' => 'uno, dos',
                ]);

            $mock->shouldReceive('generatePhrases')
                ->once()
                ->withArgs(fn ($script, $options) => $options === ['cantidad' => 7])
                ->andReturn('FRASE UNO');
        });

        $this->actingAs($this->employee)
            ->postJson('/tasks/generate-titles', [
                'script' => str_repeat('guion de prueba ', 10),
                'title' => 'Actual',
                'options' => ['cantidad' => 3, 'max_caracteres' => 50],
            ])
            ->assertCreated()
            ->assertJson(['titles' => ['Titulo uno', 'Titulo dos']])
            ->assertJsonMissingPath('thumbnails');

        $this->actingAs($this->employee)
            ->postJson('/ai/copy', [
                'script' => str_repeat('guion de prueba ', 10),
                'options' => ['incluir_cta' => false, 'emojis' => 'no'],
            ])
            ->assertCreated()
            ->assertJsonPath('copy.title', 'Titulo');

        $this->actingAs($this->employee)
            ->postJson('/ai/phrases', [
                'script' => str_repeat('guion de prueba ', 10),
                'options' => ['cantidad' => 7],
            ])
            ->assertCreated()
            ->assertJsonPath('phrases', 'FRASE UNO');

        $this->actingAs($this->employee)
            ->postJson('/tasks/generate-titles', [
                'script' => str_repeat('guion de prueba ', 10),
                'options' => ['invalida' => true],
            ])
            ->assertStatus(422);
    }
}
