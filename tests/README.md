# Tests

Unit tests for the parts of Socio that need no database (IBAN and encryption, alphabetical order, accent colours, CSV,
page addresses, the error log, logo uploads): `tests/unit/`. Signing in – that a login code only works in the browser
that asked for it, and that signing out ends a session everywhere – is tested against a database in memory, built by the
migrations: `tests/database/`. Nothing is sent (CodeIgniter's e-mail mock). They use CodeIgniter's test tools and PHPUnit.

```bash
ddev exec vendor/bin/phpunit        # or, with PHP installed locally: composer test
```

Reports go to `build/` (ignored by git). See the CodeIgniter user guide, "Testing", for writing more tests.
