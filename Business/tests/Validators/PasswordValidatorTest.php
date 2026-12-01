<?php
declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\PasswordValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordValidatorTest extends TestCase
{
    private PasswordValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PasswordValidator();
    }

    public function testAcceptsValidPasswordChange(): void
    {
        self::assertSame([], $this->validator->validateChange([
            'current_password' => 'Current123!',
            'new_password' => 'NewPassword123!',
            'confirm_password' => 'NewPassword123!',
        ]));
    }

    #[DataProvider('invalidChangeProvider')]
    public function testRejectsInvalidPasswordChanges(array $data, string $field): void
    {
        self::assertArrayHasKey($field, $this->validator->validateChange($data));
    }

    public static function invalidChangeProvider(): array
    {
        return [
            'current password required' => [
                ['new_password' => 'NewPassword123!', 'confirm_password' => 'NewPassword123!'],
                'current_password',
            ],
            'minimum length' => [
                ['current_password' => 'Current123!', 'new_password' => 'short', 'confirm_password' => 'short'],
                'new_password',
            ],
            'must differ from current password' => [
                ['current_password' => 'Current123!', 'new_password' => 'Current123!', 'confirm_password' => 'Current123!'],
                'new_password',
            ],
            'confirmation must match' => [
                ['current_password' => 'Current123!', 'new_password' => 'NewPassword123!', 'confirm_password' => 'OtherPassword123!'],
                'confirm_password',
            ],
        ];
    }

    public function testAcceptsValidTemporaryPassword(): void
    {
        self::assertSame([], $this->validator->validateReset([
            'temporary_password' => 'Temporary123!',
        ]));
    }

    public function testRejectsShortTemporaryPassword(): void
    {
        self::assertArrayHasKey('temporary_password', $this->validator->validateReset([
            'temporary_password' => 'short',
        ]));
    }
}
