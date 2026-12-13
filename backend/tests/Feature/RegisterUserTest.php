<?php

namespace Tests\Feature;

use App\Mail\ConfirmacionRegistroMail;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Facultad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Utilities\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RegisterUserTest extends TestCase
{
    use RefreshDatabase;

    private Rol $rolAdmin;
    private Rol $rolDocente;
    private Usuario $adminUser;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        // Permiso requerido por PermissionMiddleware
        $permisoUsuarios = Permiso::create([
            'nombre'      => 'GESTIONAR_USUARIOS',
            'descripcion' => 'Permiso para gestionar usuarios',
        ]);

        // Crear roles base
        $this->rolAdmin = Rol::create([
            'nombre'      => 'ADMINISTRADOR',
            'descripcion' => 'Administrador del sistema',
        ]);
        $this->rolAdmin->permisos()->attach($permisoUsuarios->id_permiso);

        $this->rolDocente = Rol::create([
            'nombre'      => 'DOCENTE',
            'descripcion' => 'Docente del sistema',
        ]);

        // Crear usuario administrador para autenticación
        $this->adminUser = Usuario::create([
            'nombre'        => 'Admin',
            'apellido'      => 'Test',
            'correo'        => 'admin@test.com',
            'username'      => 'admin_test',
            'password_hash' => PasswordHasher::hash('Admin1234'),
            'id_rol'        => $this->rolAdmin->id_rol,
            'estado'        => 'ACTIVO',
        ]);

        // Generar token Sanctum para las peticiones autenticadas
        $this->token = $this->adminUser->createToken('test-token')->plainTextToken;
    }

    /**
     * Helper para hacer peticiones autenticadas.
     */
    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept'        => 'application/json',
        ];
    }

    /**
     * Payload válido base para crear un usuario.
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'nombre'   => 'Carlos',
            'apellido' => 'González',
            'correo'   => 'carlos.gonzalez@umss.edu.bo',
            'username' => 'carlos_g',
            'password' => 'Segura123',
            'id_rol'   => $this->rolDocente->id_rol,
        ], $overrides);
    }

    public function test_registro_guarda_materias_solo_para_docentes_y_revierte_pares_invalidos(): void
    {
        Mail::fake();
        $facultad = Facultad::create(['codigo' => 'F-REG', 'nombre' => 'Facultad de prueba']);
        $carrera = Carrera::create([
            'id_facultad' => $facultad->id_facultad,
            'codigo' => 'C-REG',
            'nombre' => 'Carrera de prueba',
        ]);
        $materia = Asignatura::create(['codigo' => 'MAT-REG', 'nombre' => 'Materia de prueba']);
        $asignacion = ['id_carrera' => $carrera->id_carrera, 'id_asignatura' => $materia->id_asignatura];
        $payload = $this->validPayload(['materias' => [$asignacion]]);

        $this->postJson('/api/usuarios', $payload, $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('materias');
        $this->assertDatabaseMissing('usuario', ['username' => $payload['username']]);

        $materia->carreras()->attach($carrera->id_carrera);
        $this->postJson('/api/usuarios', array_replace($payload, ['id_rol' => $this->rolAdmin->id_rol]), $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('materias');
        Mail::assertNothingSent();

        $respuesta = $this->postJson('/api/usuarios', $payload, $this->authHeaders())->assertCreated();
        $this->assertDatabaseHas('docente_asignatura', $asignacion + [
            'id_usuario' => $respuesta->json('usuario.id_usuario'),
        ]);
        Mail::assertSent(ConfirmacionRegistroMail::class, fn ($mail) => $mail->hasTo($payload['correo']));
    }

    public function test_lista_de_roles_usa_ids_reales_y_excluye_estudiante(): void
    {
        $rolEstudiante = Rol::firstOrCreate(
            ['nombre' => 'ESTUDIANTE'],
            ['descripcion' => 'Cuenta de estudiante']
        );

        $this->getJson('/api/roles', $this->authHeaders())
            ->assertOk()
            ->assertJsonFragment(['id_rol' => $this->rolAdmin->id_rol, 'nombre' => 'ADMINISTRADOR'])
            ->assertJsonFragment(['id_rol' => $this->rolDocente->id_rol, 'nombre' => 'DOCENTE'])
            ->assertJsonMissing(['id_rol' => $rolEstudiante->id_rol, 'nombre' => 'ESTUDIANTE']);
    }

    public function test_administrador_puede_cambiar_el_rol_de_un_usuario_existente(): void
    {
        $rolControl = Rol::create(['nombre' => 'CONTROL_INGRESO', 'descripcion' => 'Control de ingreso']);
        $usuario = Usuario::create([
            'nombre' => 'Docente', 'apellido' => 'Prueba',
            'correo' => 'docente.cambio@umss.edu.bo', 'username' => 'docente_cambio',
            'password_hash' => PasswordHasher::hash('Docente123'),
            'id_rol' => $this->rolDocente->id_rol, 'estado' => 'ACTIVO',
        ]);

        $this->putJson("/api/usuarios/{$usuario->id_usuario}", [
            'nombre' => $usuario->nombre, 'apellido' => $usuario->apellido,
            'correo' => $usuario->correo, 'username' => $usuario->username,
            'id_rol' => $rolControl->id_rol, 'estado' => 'ACTIVO',
        ], $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('id_rol', $rolControl->id_rol)
            ->assertJsonPath('rol.nombre', 'CONTROL_INGRESO');

        $this->assertDatabaseHas('usuario', [
            'id_usuario' => $usuario->id_usuario,
            'id_rol' => $rolControl->id_rol,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // Test 1: Creación exitosa y disponibilidad inmediata
    // ─────────────────────────────────────────────────────────────

    public function test_crea_usuario_valido_y_queda_disponible_para_consulta(): void
    {
        Mail::fake();
        $payload = $this->validPayload();

        $response = $this->postJson('/api/usuarios', $payload, $this->authHeaders());

        // 1. Verificar código 201 Created
        $response->assertStatus(201);
        Mail::assertSent(ConfirmacionRegistroMail::class, fn ($mail) => $mail->hasTo($payload['correo']));

        // 2. Verificar estructura de la respuesta
        $response->assertJsonStructure([
            'message',
            'usuario' => [
                'id_usuario',
                'nombre',
                'apellido',
                'correo',
                'username',
                'id_rol',
                'estado',
                'rol' => ['id_rol', 'nombre'],
            ],
        ]);

        // 3. Verificar que password_hash NO se expone en la respuesta
        $response->assertJsonMissing(['password_hash']);

        // 4. Verificar valores retornados
        $response->assertJson([
            'message' => 'Usuario registrado correctamente.',
            'usuario' => [
                'nombre'   => 'Carlos',
                'apellido' => 'González',
                'correo'   => 'carlos.gonzalez@umss.edu.bo',
                'username' => 'carlos_g',
                'estado'   => 'ACTIVO',
            ],
        ]);

        // 5. Verificar que existe en la base de datos
        $this->assertDatabaseHas('usuario', [
            'correo'   => 'carlos.gonzalez@umss.edu.bo',
            'username' => 'carlos_g',
            'estado'   => 'ACTIVO',
        ]);

        // 6. Verificar disponibilidad inmediata vía GET
        $userId = $response->json('usuario.id_usuario');
        $showResponse = $this->getJson("/api/usuarios/{$userId}", $this->authHeaders());

        $showResponse->assertStatus(200)
            ->assertJson([
                'username' => 'carlos_g',
                'correo'   => 'carlos.gonzalez@umss.edu.bo',
            ]);
    }

    public function test_registro_persiste_si_falla_el_transporte_de_correo(): void
    {
        $payload = $this->validPayload();
        Mail::shouldReceive('to')->twice()->with($payload['correo'])
            ->andThrow(new TransportException('No se pudo conectar con SMTP.'));

        $cuenta = $this->postJson('/api/usuarios', $payload, $this->authHeaders())->assertCreated();
        $id = $cuenta->json('usuario.id_usuario');
        $ruta = "/api/cuentas/{$id}/reenviar-confirmacion";
        $this->postJson($ruta, [], $this->authHeaders())->assertStatus(503);

        Mail::fake();
        $this->postJson($ruta, [], $this->authHeaders())->assertOk();
        Mail::assertSent(ConfirmacionRegistroMail::class, fn ($mail) => $mail->hasTo($payload['correo']));
        $this->assertDatabaseHas('usuario', ['correo' => $payload['correo']]);
        $this->assertSame(1, Usuario::where('correo', $payload['correo'])->count());
    }

    public function test_correo_del_personal_permite_configurar_contrasena_una_sola_vez(): void
    {
        Mail::fake();
        $payload = $this->validPayload();
        $response = $this->postJson('/api/usuarios', $payload, $this->authHeaders())->assertCreated();
        $usuario = Usuario::findOrFail($response->json('usuario.id_usuario'));
        $usuario->createToken('sesión previa');

        $correo = Mail::sent(ConfirmacionRegistroMail::class)->sole();
        $correo->assertSeeInHtml('Datos de su cuenta');
        $correo->assertSeeInHtml($payload['username']);
        $correo->assertSeeInHtml($payload['correo']);
        $correo->assertSeeInHtml('Configurar mi contraseña');
        $correo->assertDontSeeInHtml($payload['password']);
        parse_str(parse_url($correo->enlaceConfiguracion, PHP_URL_FRAGMENT), $parametros);

        $this->postJson('/api/configurar-contrasena/verificar', $parametros)->assertOk();
        $datos = $parametros + ['password' => 'NuevaClave123', 'password_confirmation' => 'NuevaClave123'];
        $this->postJson('/api/configurar-contrasena', $datos)->assertOk();
        $this->assertTrue(PasswordHasher::verify('NuevaClave123', $usuario->fresh()->password_hash));
        $this->assertSame(0, $usuario->tokens()->count());
        $this->postJson('/api/configurar-contrasena', $datos)->assertUnprocessable();
    }

    public function test_enlace_de_configuracion_caduca(): void
    {
        Mail::fake();
        $this->postJson('/api/usuarios', $this->validPayload(), $this->authHeaders())->assertCreated();
        $correo = Mail::sent(ConfirmacionRegistroMail::class)->sole();
        parse_str(parse_url($correo->enlaceConfiguracion, PHP_URL_FRAGMENT), $parametros);

        $this->travel(31)->minutes();
        $this->postJson('/api/configurar-contrasena/verificar', $parametros)->assertUnprocessable();
    }

    public function test_password_se_hashea_correctamente_y_no_se_guarda_en_texto_plano(): void
    {
        $payload = $this->validPayload(['password' => 'MiClave99']);

        $this->postJson('/api/usuarios', $payload, $this->authHeaders())
            ->assertStatus(201);

        $usuario = Usuario::where('username', 'carlos_g')->first();

        // El password_hash no debe ser el texto plano.
        $this->assertNotEquals('MiClave99', $usuario->password_hash);
        $this->assertTrue(PasswordHasher::verify('MiClave99', $usuario->password_hash));

        $this->postJson('/api/login', ['username' => 'carlos_g', 'password' => 'MiClave99'])
            ->assertOk()
            ->assertJsonPath('usuario.username', 'carlos_g');
    }

    public function test_estado_por_defecto_es_activo(): void
    {
        $payload = $this->validPayload();
        unset($payload['estado']); // No enviar estado

        $response = $this->postJson('/api/usuarios', $payload, $this->authHeaders());

        $response->assertStatus(201)
            ->assertJsonPath('usuario.estado', 'ACTIVO');
    }

    public function test_normaliza_estado_en_minusculas_a_mayusculas(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'estado' => 'activo',
        ]), $this->authHeaders());

        $response->assertCreated()
            ->assertJsonPath('usuario.estado', 'ACTIVO');

        $this->assertDatabaseHas('usuario', [
            'username' => 'carlos_g',
            'estado' => 'ACTIVO',
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // Test 2: Validación de unicidad (correo y username)
    // ─────────────────────────────────────────────────────────────

    public function test_rechaza_correo_duplicado_con_422(): void
    {
        // Crear primer usuario
        $this->postJson('/api/usuarios', $this->validPayload(), $this->authHeaders())
            ->assertStatus(201);

        // Intentar crear segundo usuario con el mismo correo
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'username' => 'otro_user',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['correo']);
    }

    public function test_rechaza_username_duplicado_con_422(): void
    {
        // Crear primer usuario
        $this->postJson('/api/usuarios', $this->validPayload(), $this->authHeaders())
            ->assertStatus(201);

        // Intentar crear segundo usuario con el mismo username
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'correo' => 'otro@umss.edu.bo',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['username']);
    }

    // ─────────────────────────────────────────────────────────────
    // Test 3: Validación de contraseña
    // ─────────────────────────────────────────────────────────────

    public function test_rechaza_password_corta(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'password' => 'Abc1',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_rechaza_password_solo_letras(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'password' => 'SoloLetras',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_rechaza_password_solo_numeros(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'password' => '12345678',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    // ─────────────────────────────────────────────────────────────
    // Test 4: Validación de rol
    // ─────────────────────────────────────────────────────────────

    public function test_rechaza_rol_inexistente(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'id_rol' => 99999,
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_rol']);
    }

    public function test_rechaza_id_rol_no_numerico(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'id_rol' => 'ADMINISTRADOR',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_rol']);
    }

    // ─────────────────────────────────────────────────────────────
    // Validación adicional de campos
    // ─────────────────────────────────────────────────────────────

    public function test_rechaza_username_con_caracteres_especiales(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'username' => 'user@name!',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['username']);
    }

    public function test_rechaza_nombre_demasiado_corto(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload([
            'nombre' => 'A',
        ]), $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['nombre']);
    }

    public function test_rechaza_peticion_no_autenticada(): void
    {
        $response = $this->postJson('/api/usuarios', $this->validPayload(), [
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(401);
    }

    // ─────────────────────────────────────────────────────────────
    // Autorización por Rol (ADMINISTRADOR requerido)
    // ─────────────────────────────────────────────────────────────

    public function test_usuario_autenticado_con_rol_docente_es_rechazado_con_403(): void
    {
        $docenteUser = Usuario::create([
            'nombre'        => 'Docente',
            'apellido'      => 'Test',
            'correo'        => 'docente@test.com',
            'username'      => 'docente_test',
            'password_hash' => PasswordHasher::hash('Docente1234'),
            'id_rol'        => $this->rolDocente->id_rol,
            'estado'        => 'ACTIVO',
        ]);
        $docenteToken = $docenteUser->createToken('docente-token')->plainTextToken;

        $response = $this->postJson('/api/usuarios', $this->validPayload(), [
            'Authorization' => 'Bearer ' . $docenteToken,
            'Accept'        => 'application/json',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'No tiene permisos para realizar esta acción.',
            ]);
    }

    public function test_usuario_autenticado_con_rol_control_ingreso_es_rechazado_con_403(): void
    {
        $rolControl = Rol::create([
            'nombre'      => 'CONTROL_INGRESO',
            'descripcion' => 'Personal de control de ingreso',
        ]);

        $controlUser = Usuario::create([
            'nombre'        => 'Control',
            'apellido'      => 'Test',
            'correo'        => 'control@test.com',
            'username'      => 'control_test',
            'password_hash' => PasswordHasher::hash('Control1234'),
            'id_rol'        => $rolControl->id_rol,
            'estado'        => 'ACTIVO',
        ]);
        $controlToken = $controlUser->createToken('control-token')->plainTextToken;

        $response = $this->postJson('/api/usuarios', $this->validPayload(), [
            'Authorization' => 'Bearer ' . $controlToken,
            'Accept'        => 'application/json',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'message' => 'No tiene permisos para realizar esta acción.',
            ]);
    }
}
