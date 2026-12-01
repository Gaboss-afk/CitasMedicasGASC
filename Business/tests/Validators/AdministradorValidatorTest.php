<?php

declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\AdministradorValidator;
use PHPUnit\Framework\TestCase;

final class AdministradorValidatorTest extends TestCase
{
    private AdministradorValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new AdministradorValidator();
    }

    public function testAcceptsValidCreationData(): void
    {
        self::assertSame([], $this->validator->validateCreate([
            'nombre_completo' => 'Maria Elena Rodriguez',
            'username' => 'maria_admin',
            'password' => 'Clave123',
        ]));
    }

    public function testRequiresNameUsernameAndEightCharacterPasswordOnCreate(): void
    {
        $errors = $this->validator->validateCreate([
            'nombre_completo' => ' ',
            'username' => '',
            'password' => '1234567',
        ]);

        self::assertArrayHasKey('nombre_completo', $errors);
        self::assertArrayHasKey('username', $errors);
        self::assertArrayHasKey('password', $errors);
    }

    public function testUpdateDoesNotRequirePassword(): void
    {
        self::assertSame([], $this->validator->validateUpdate([
            'nombre_completo' => 'Maria Elena Rodriguez',
            'username' => 'maria_admin',
        ]));
    }
}
