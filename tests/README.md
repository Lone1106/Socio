# Tests

Unit tests for the parts of Socio that need no database (IBAN and encryption, alphabetical order, accent colours, CSV,
page addresses): `tests/unit/`. They use CodeIgniter's test tools and PHPUnit.

```bash
ddev exec vendor/bin/phpunit        # or, with PHP installed locally: composer test
```

Reports go to `build/` (ignored by git). See the CodeIgniter user guide, "Testing", for writing more tests.
