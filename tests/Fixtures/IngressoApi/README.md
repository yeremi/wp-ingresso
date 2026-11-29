# Ingresso API fixtures

Real responses of the public Ingresso content API (`https://api-content.ingresso.com/v0`), used by
`tests/Unit/Infrastructure/Integration/Repository/RealApiFixturesTest.php` so the mapping is tested
against what the API really returns, without network access.

- Captured from Brazil on the date in `index.json` (`capturedAt`); the API is geo-blocked elsewhere.
- City 1 (São Paulo), partnership `home` (the public one), theater 413, the first film and session
  found. No credentials are involved; the data is public cinema listings.
- Every list is cut to 5 items, nested ones too (`index.json` keeps each top-level `originalCount`);
  theater phone numbers are blanked.
- `raw/*.json.gz` are the untrimmed responses (and a 500-event sample of the ~19,000 events of
  `/events/partnership/home`), to re-check the mapping of every item offline.
- `index.json` records the endpoint, status and shape of every response, including the error cases
  the plugin relies on (404 for an unknown film or session, 204 for an unknown city).

Re-capture when the API changes, from a Brazilian connection (or a VPN with a Brazilian exit):

```
python3 bin/capture-api-fixtures.py tests/Fixtures/IngressoApi
composer test
```

The capture runs into a temporary folder and replaces this one only when every response has the
expected status (200, or the 404/204 of the error cases), so a 403 from outside Brazil or a timeout
never overwrites good fixtures. This README is kept. Review the diff before committing.
