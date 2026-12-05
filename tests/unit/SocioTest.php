<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Csv;
use App\Libraries\EncryptionKey;
use App\Libraries\Iban;
use App\Libraries\PrivateLogHandler;
use App\Libraries\Text;
use App\Libraries\Theme;
use App\Validation\SocioRules;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Pure functions of Socio (no database): IBAN and encryption, sorting, search patterns, accent colours, CSV, links,
 * the error log.
 *
 * @internal
 */
final class SocioTest extends CIUnitTestCase
{
    public function testIban(): void
    {
        $this->assertTrue(Iban::valid('DE89 3704 0044 0532 0130 00'));
        $this->assertFalse(Iban::valid('DE89 3704 0044 0532 0130 01'));
        $this->assertFalse(Iban::valid('hello'));
        $this->assertSame('DE89 3704 0044 0532 0130 00', Iban::format('de89370400440532013000'));
        $this->assertSame('DE89 •••• •••• •••• •••• 3000', Iban::mask('DE89370400440532013000'));
        $this->assertTrue(Iban::isEncrypted('ci4:abc'));
        $this->assertFalse(Iban::isEncrypted('DE89370400440532013000'));
        $this->assertFalse(Iban::isEncrypted('enc1:abc')); // the format before CodeIgniter – converted by a migration
    }

    public function testEncryptionRoundTrip(): void
    {
        config('Encryption')->key = random_bytes(32);
        Services::resetSingle('encrypter');

        $stored = Iban::encrypt('DE89370400440532013000');
        $this->assertTrue(Iban::isEncrypted($stored));
        $this->assertStringNotContainsString('DE89', $stored);
        $this->assertSame('DE89370400440532013000', Iban::decrypt($stored));
        $this->assertNull(Iban::decrypt('ci4:' . base64_encode('garbage')));

        // Another key can't decrypt it
        config('Encryption')->key = random_bytes(32);
        Services::resetSingle('encrypter');
        $this->assertNull(Iban::decrypt($stored));
    }

    public function testValidationRules(): void
    {
        $rules = new SocioRules();
        $this->assertTrue($rules->hex_color('#4b57e0'));
        $this->assertFalse($rules->hex_color('red'));
        $this->assertFalse($rules->hex_color(null));
        $this->assertTrue($rules->valid_iban('DE89 3704 0044 0532 0130 00'));
        $this->assertFalse($rules->valid_iban('DE00'));
    }

    public function testAlphabeticalOrderPutsUmlautsWithTheirBaseLetter(): void
    {
        $names = ['Zander', 'Özdemir', 'Olsen', 'Ackermann'];
        usort($names, [Text::class, 'compareAlphabetically']);
        $this->assertSame(['Ackermann', 'Olsen', 'Özdemir', 'Zander'], $names);
        $this->assertSame('strasse', Text::alphaKey('Straße'));
    }

    public function testLikePatternEscapesWildcards(): void
    {
        $this->assertSame('%50\\%\\_off%', Text::likeContains('50%_OFF'));
    }

    public function testAccentColoursAreReadable(): void
    {
        foreach (['#ffff00', '#4b57e0', '#000080', '#00ff00', '#ffffff'] as $chosen) {
            $colors = Theme::accentColors($chosen);
            // White text on buttons, accent text on the light and the dark background
            $this->assertGreaterThanOrEqual(4.5, Theme::contrastRatio($colors['primary'], '#ffffff'), $chosen);
            $this->assertGreaterThanOrEqual(4.5, Theme::contrastRatio($colors['primary_dark'], '#1a1a1a'), $chosen);
        }
        $this->assertSame(Theme::DEFAULT_COLOR, Theme::normalize('red'));
    }

    public function testCsvFormulaProtection(): void
    {
        $this->assertSame("'=SUM(A1)", Csv::protect('=SUM(A1)'));
        $this->assertSame('=SUM(A1)', Csv::unprotect("'=SUM(A1)"));
        $this->assertSame('Anna', Csv::protect('Anna'));
        $this->assertSame("\xEF\xBB\xBFa;b\n'-1;x\n", Csv::build(['a', 'b'], [['-1', 'x']]));
    }

    public function testCsvColumnsAreRecognisedInBothLanguages(): void
    {
        $this->assertSame('mitgliedsnr', Csv::norm('Mitglieds-Nr.'));
        [$map, $ignored] = Csv::mapHeader(['Mitgliedsnr.', 'Vorname', 'Last name', 'E-Mail', 'PLZ', 'IBAN', 'Lieblingsfarbe']);
        $this->assertSame([0 => 'member_no', 1 => 'first_name', 2 => 'last_name', 3 => 'email', 4 => 'zip'], $map);
        // The IBAN is never imported
        $this->assertSame(['IBAN', 'Lieblingsfarbe'], $ignored);
    }

    public function testPageAddresses(): void
    {
        $this->assertSame('member-view/12', page_path('member_view', ['id' => 12]));
        $this->assertSame('members?status=active&q=M%C3%BCller', page_path('members', ['status' => 'active', 'q' => 'Müller']));
        $this->assertSame('members-export?template=1', page_path('members_export', ['template' => 1]));
    }

    public function testTheErrorLogGetsNoAddressesOrSecrets(): void
    {
        // What CodeIgniter's mail library logs itself: the server's replies, quoting refused recipients (Postfix with <>,
        // Exchange without), then writing to the server failed while the base64-encoded SMTP password was being sent
        $transcript = "hello: 250-mail.example.org\nto: 550 5.1.1 <anna.mueller@example.org>: Recipient address rejected\n"
            . "to: 550 5.1.10 RESOLVER.ADR.RecipientNotFound; Recipient bernd@example.org not found\n"
            . 'Unable to send data: ' . base64_encode('secret-password') . "\nmore: 250 OK";
        $logged = PrivateLogHandler::clean($transcript);

        $this->assertStringContainsString('550 5.1.1 <an••••••••••@example.org>', $logged);
        $this->assertStringContainsString('Recipient be•••@example.org not found', $logged); // the domain helps to find the cause
        $this->assertStringNotContainsString(base64_encode('secret-password'), $logged);
        $this->assertStringEndsWith('Unable to send data: […]', $logged);

        // A message the library couldn't hand over – with its login code – is left out just the same
        $logged = PrivateLogHandler::clean("data: 354 go ahead\nUnable to send data: Subject: Your login code\n\n    123456\n");
        $this->assertStringNotContainsString('123456', $logged);
        $this->assertSame('Without any of it, nothing changes.', PrivateLogHandler::clean('Without any of it, nothing changes.'));
    }

    public function testEncryptionKeyIsWrittenIntoEnvOnlyWhereEmpty(): void
    {
        $key = EncryptionKey::generate();
        $this->assertMatchesRegularExpression('/^hex2bin:[0-9a-f]{64}$/', $key);

        $env = "# Key – create it\nencryption.key =\napp.baseURL = 'x'\n";
        $this->assertSame("# Key – create it\nencryption.key = {$key}\napp.baseURL = 'x'\n", EncryptionKey::insertInto($env, $key));
        $this->assertSame("encryption.key = {$key}\n", EncryptionKey::insertInto("encryption.key = ''\n", $key));
        // No active line (only a comment) – appended
        $this->assertSame("# encryption.key = old\na = 1\nencryption.key = {$key}\n", EncryptionKey::insertInto("# encryption.key = old\na = 1", $key));
        // An existing key is never replaced
        $this->assertNull(EncryptionKey::insertInto("encryption.key = hex2bin:abcd\n", $key));
    }
}
