<?php
declare(strict_types=1);

use App\Core\{Auth, HttpException, Validator};
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    public function testPasswordHashAndVerify(): void
    {
        $h = Auth::hash('password123');
        $this->assertNotSame('password123', $h);
        $this->assertTrue(Auth::verify('password123', $h));
        $this->assertFalse(Auth::verify('wrong-password', $h));
    }
    public function testCsrfTokenValidation(): void
    {
        $_SESSION = [];
        $t = Auth::csrfToken();
        $this->assertTrue(Auth::validateCsrf($t));
        $this->assertFalse(Auth::validateCsrf('nope'));
        $this->assertFalse(Auth::validateCsrf(null));
    }
    public function testValidatorRejectsBadInput(): void
    {
        try {
            Validator::validate(['email' => 'not-an-email', 'password' => 'short'], ['email' => 'required|email', 'password' => 'required|string|min:8']);
            $this->fail('Expected validation exception');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('email', $e->errors);
            $this->assertArrayHasKey('password', $e->errors);
        }
    }
    public function testValidatorCastsAndAccepts(): void
    {
        $v = Validator::validate(['lat' => '14.95', 'stars' => '5'], ['lat' => 'required|numeric|between:-90,90', 'stars' => 'required|int|between:1,5']);
        $this->assertSame(14.95, $v['lat']);
        $this->assertSame(5, $v['stars']);
    }
}
