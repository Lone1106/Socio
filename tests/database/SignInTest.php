<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\Auth;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Signing in, with a database in memory and CodeIgniter's mocks for the session and e-mail (nothing is sent):
 * - the login code is kept for the sign-in that asked for it – only in that browser, and only the mailed one works;
 * - signing out ends the session under every ID it had; a new password or e-mail address ends the other sessions;
 * - a test version doesn't lock its public demo account after wrong codes.
 *
 * @internal
 */
final class SignInTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private const ADMIN    = 'admin@example.org';
    private const PASSWORD = 'Admin-Test-Password-1';

    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['login_throttle', 'audit_log', 'users'] as $table) {
            $this->db->table($table)->emptyTable();
        }
        $this->db->table('users')->insert(['name' => 'Admin Test', 'email' => self::ADMIN, 'role' => 'admin',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT), 'created_at' => date('Y-m-d H:i:s')]);
        $this->adminId = (int) $this->db->insertID();
    }

    protected function tearDown(): void
    {
        config('Socio')->testMode = false;
        parent::tearDown();
    }

    public function testPasswordThenTheMailedCodeSignsIn(): void
    {
        $auth = $this->requestCode();
        $this->assertSame([self::ADMIN], $this->mailedTo());
        $this->assertFalse($this->db->tableExists('login_codes'), 'codes are no longer stored in the database');
        $this->assertTrue($auth->verifyLoginCode($this->mailedCode()));
        $this->assertTrue($auth->isAdmin());
        $this->assertSame($this->adminId, (int) $_SESSION['uid']);
    }

    public function testAWrongPasswordGetsNoCode(): void
    {
        $this->newBrowser();
        $this->assertSame(Auth::loginFailedMessage(), (new Auth())->attemptLogin(self::ADMIN, 'wrong password'));
        $this->assertSame(Auth::loginFailedMessage(), (new Auth())->attemptLogin('nobody@example.org', self::PASSWORD));
        $this->assertSame([], $this->mailedTo());
    }

    public function testEachBrowserKeepsItsOwnCode(): void
    {
        $this->requestCode();
        $first     = $_SESSION;
        $firstCode = $this->mailedCode();
        $this->requestCode(); // the same account signs in in another browser
        $second = $_SESSION;

        // The first browser's code doesn't work in the second, and a wrong try there doesn't count in the first
        $_SESSION = $second;
        $this->assertIsString((new Auth())->verifyLoginCode($firstCode === $this->mailedCode() ? $this->wrongCode() : $firstCode));
        $_SESSION = $first;
        $this->assertTrue((new Auth())->verifyLoginCode($firstCode));
    }

    public function testFiveWrongCodesEndTheSignInAndLockTheAccount(): void
    {
        $auth    = $this->requestCode();
        $answers = [];
        while ($auth->hasPendingLogin() && count($answers) < 10) {
            $answers[] = $auth->verifyLoginCode($this->wrongCode());
        }
        $this->assertCount(Auth::CODE_MAX_ATTEMPTS, $answers);
        $this->assertSame(Auth::loginFailedMessage(), end($answers));
        $this->assertTrue($auth->isLocked(model(UserModel::class)->findUser($this->adminId)));
    }

    public function testATestVersionDoesntLockItsDemoAccount(): void
    {
        config('Socio')->testMode = true; // codes appear on screen instead of being mailed
        $auth = $this->requestCode();
        $this->assertSame([], $this->mailedTo());
        $_SESSION['2fa_code'] = password_hash('111111', PASSWORD_DEFAULT); // known, so '000000' is surely wrong
        for ($i = 0; $i < Auth::CODE_MAX_ATTEMPTS; $i++) {
            $this->assertIsString($auth->verifyLoginCode('000000'));
        }
        $this->assertFalse($auth->isLocked(model(UserModel::class)->findUser($this->adminId)), 'the next visitor can still sign in');
        // Wrong codes still count against the visitor's IP address
        $ip = $this->db->table('login_throttle')->where('key', $auth->clientIpKey())->get()->getRowArray();
        $this->assertSame(Auth::CODE_MAX_ATTEMPTS, (int) $ip['fails']);
    }

    public function testSigningOutEndsTheSessionUnderEveryId(): void
    {
        $this->signIn();
        $replaced = $_SESSION; // the data a session ID keeps after CodeIgniter replaced it
        $this->signIn();       // another browser
        $otherBrowser = $_SESSION;

        $_SESSION = $replaced;
        (new Auth())->logout();

        $_SESSION = $replaced;
        $this->assertNull((new Auth())->user(), 'the replaced ID is signed out too');
        $_SESSION = $otherBrowser;
        $this->assertNotNull((new Auth())->user(), 'other sign-ins go on');
    }

    public function testANewAddressOrPasswordEndsTheOtherSessions(): void
    {
        foreach ([['email' => 'admin.new@example.org'], ['password_hash' => password_hash('Another-Password-2', PASSWORD_DEFAULT)]] as $change) {
            $this->signIn();
            $other = $_SESSION;
            $this->signIn();
            $mine = $_SESSION;

            model(UserModel::class)->setFields($this->adminId, $change);
            (new Auth())->credentialsChanged($this->adminId); // the session that made the change goes on

            $this->assertNotNull((new Auth())->user(), key($change) . ': this session goes on');
            $_SESSION = $other;
            $this->assertNull((new Auth())->user(), key($change) . ': the other session ends');
            $_SESSION = $mine;
            model(UserModel::class)->setFields($this->adminId, ['email' => self::ADMIN, 'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)]);
        }
    }

    // ------------------------------------------------------------------------------------------- helpers

    /** A fresh browser that entered the right password and got a code. */
    private function requestCode(): Auth
    {
        $this->newBrowser();
        $auth = new Auth();
        $user = $auth->attemptLogin(self::ADMIN, self::PASSWORD);
        $this->assertIsArray($user);
        $auth->sendLoginCode($user);

        return $auth;
    }

    private function signIn(): void
    {
        $auth = $this->requestCode();
        $this->assertTrue($auth->verifyLoginCode($this->mailedCode()));
    }

    /** A fresh session, and no e-mail sent yet. */
    private function newBrowser(): void
    {
        $_SESSION                 = [];
        service('email')->archive = [];
    }

    /** @return list<string> recipients of the e-mail sent since newBrowser() */
    private function mailedTo(): array
    {
        return array_values(service('email')->archive['recipients'] ?? []);
    }

    private function mailedCode(): string
    {
        $this->assertMatchesRegularExpression('/^\s*(\d{6})$/m', (string) (service('email')->archive['altMessage'] ?? ''));
        preg_match('/^\s*(\d{6})$/m', (string) service('email')->archive['altMessage'], $m);

        return $m[1];
    }

    /** A code that is surely wrong (not the one in the e-mail). */
    private function wrongCode(): string
    {
        preg_match('/^\s*(\d{6})$/m', (string) (service('email')->archive['altMessage'] ?? ''), $m);

        return ($m[1] ?? '') === '000001' ? '000002' : '000001';
    }
}
