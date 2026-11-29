"""Captures the Ingresso API responses the plugin uses into test fixtures (public API, no
credentials). Run it from Brazil: the API is geo-blocked elsewhere.

- Every list is cut to a few items (recursively, so nested days/theaters/sessions stay small);
  index.json keeps each response's endpoint, status, shape and original top-level count.
- raw/*.json.gz keep the untrimmed lists, to re-check the mapping of every item offline.
- Data endpoints must answer 200, or nothing is written: the capture runs into a temporary folder
  that replaces the fixtures only when every response is as expected (a 403 outside Brazil, a
  timeout or a changed status never overwrites good fixtures).

Usage: python3 bin/capture-api-fixtures.py tests/Fixtures/IngressoApi
"""
import datetime
import gzip
import json
import os
import shutil
import subprocess
import sys
import tempfile

BASE = 'https://api-content.ingresso.com/v0'
CITY, PARTNER, THEATER, OTHER_THEATER = '1', 'home', '413', '1692'
KEEP = 5
# Public listing data, but nothing the tests need: blanked.
BLANK_KEYS = {'telephones': []}


def get(path):
    """GET with curl and its own identity (the API's CDN blocks Python's default User-Agent)."""
    with tempfile.NamedTemporaryFile() as body:
        done = subprocess.run(
            ['curl', '-s', '-o', body.name, '-w', '%{http_code}', '-H', 'Accept: application/json',
             '--max-time', '60', BASE + path],
            capture_output=True, text=True)
        if done.returncode != 0:
            raise SystemExit(f'curl failed ({done.returncode}) for {path}: nothing was written.')
        with open(body.name, 'rb') as f:
            return int(done.stdout or 0), f.read()


def trim(value):
    if isinstance(value, list):
        return [trim(item) for item in value[:KEEP]]
    if isinstance(value, dict):
        return {key: (BLANK_KEYS[key] if key in BLANK_KEYS else trim(item)) for key, item in value.items()}
    return value


class Capture:
    def __init__(self, out):
        self.out = out
        self.raw = os.path.join(out, 'raw')
        os.makedirs(self.raw)
        self.index = {}

    def raw_sample(self, name, path, size):
        """The first `size` items of a list too big to keep whole (e.g. every event in Brazil)."""
        status, body = get(path)
        if status != 200:
            raise SystemExit(f'{name}: expected 200, got {status} for {path}. Nothing was written.')
        data = json.loads(body)
        sample = dict(data, items=data['items'][:size], sampleOf=len(data['items']))
        with gzip.open(os.path.join(self.raw, name + '.json.gz'), 'wt', encoding='utf-8') as f:
            json.dump(sample, f, ensure_ascii=False)
        print(f'{name:34} {status} sample {size} of {len(data["items"])}')

    def save(self, name, path, expect=200, raw=False):
        status, body = get(path)
        if status != expect:
            raise SystemExit(f'{name}: expected {expect}, got {status} for {path}. Nothing was written.')
        entry = {'endpoint': path, 'status': status}
        data = json.loads(body) if body.strip() else None
        if data is not None:
            entry['shape'] = 'list' if isinstance(data, list) else 'object'
            items = data if isinstance(data, list) else data.get('items') if isinstance(data, dict) else None
            if isinstance(items, list):
                entry['originalCount'] = len(items)
            with open(os.path.join(self.out, name + '.json'), 'w', encoding='utf-8') as f:
                json.dump(trim(data), f, ensure_ascii=False, indent=2)
                f.write('\n')
            if raw:
                with gzip.open(os.path.join(self.raw, name + '.json.gz'), 'wt', encoding='utf-8') as f:
                    json.dump(data, f, ensure_ascii=False)
        self.index[name] = entry
        print(f'{name:34} {status} {entry.get("shape", "-"):6} {entry.get("originalCount", "")}')
        return data


def first(items, key='id'):
    for item in items or []:
        if isinstance(item, dict) and item.get(key):
            return item
    raise SystemExit(f'No item with a "{key}" to continue the capture.')


def main(target):
    target = os.path.abspath(target)
    work = tempfile.mkdtemp(prefix='ingresso-fixtures-', dir=os.path.dirname(target))
    os.rmdir(work)
    try:
        os.makedirs(work)
        c = Capture(work)
        p = PARTNER
        c.save('states', '/states', raw=True)
        now = c.save('nowplaying', f'/templates/nowplaying/{CITY}/partnership/{p}', raw=True)
        c.save('coming-soon', f'/templates/soon/{CITY}/partnership/{p}', raw=True)
        c.save('highlights', f'/templates/highlights/{CITY}/partnership/{p}?theatersIds={THEATER}', raw=True)
        c.save('highlights-two-theaters', f'/templates/highlights/{CITY}/partnership/{p}?theatersIds={THEATER},{OTHER_THEATER}')
        c.save('highlights-no-theater', f'/templates/highlights/{CITY}/partnership/{p}?theatersIds=')
        c.save('events-partnership', f'/events/partnership/{p}')
        c.raw_sample('events-partnership-sample', f'/events/partnership/{p}', 500)
        c.save('events-city', f'/events/city/{CITY}/partnership/{p}', raw=True)
        soon = c.save('events-coming-soon', f'/events/coming-soon/partnership/{p}', raw=True)
        c.save('theaters-city', f'/theaters/city/{CITY}/partnership/{p}', raw=True)
        film = first(now.get('items'))
        film_id, film_key = film['id'], film.get('urlKey', '')
        c.save('event', f'/events/{film_id}/partnership/{p}')
        c.save('event-by-url-key', f'/events/url-key/{film_key}/partnership/{p}')
        with_trailers = first([e for e in soon.get('items', []) if e.get('trailers')])
        c.save('event-with-trailers', f'/events/{with_trailers["id"]}/partnership/{p}')
        days = c.save('sessions-city-event', f'/sessions/city/{CITY}/event/{film_id}/partnership/{p}', raw=True)
        c.save('sessions-event', f'/sessions/event/{film_id}/partnership/{p}')
        c.save('sessions-dates', f'/sessions/city/{CITY}/event/{film_id}/dates/partnership/{p}')
        c.save('sessions-theater', f'/sessions/city/{CITY}/theater/{THEATER}/partnership/{p}', raw=True)
        session = first(first(first(first(days, 'date')['theaters'], 'name')['rooms'], 'sessions')['sessions'])
        c.save('session', f'/sessions/{session["id"]}/partnership/{p}')
        # The url key of /sessions/url-key/{key}/exists is the film's (sessions have none).
        c.save('session-exists-event-url-key', f'/sessions/url-key/{film_key}/exists')
        # Error cases the plugin relies on.
        c.save('error-unknown-event', f'/events/99999999/partnership/{p}', expect=404)
        c.save('error-unknown-session', f'/sessions/99999999/partnership/{p}', expect=404)
        c.save('error-session-exists-unknown', '/sessions/url-key/no-such-session-xyz/exists', expect=404)
        c.save('error-unknown-city', f'/templates/nowplaying/999999/partnership/{p}', expect=204)
        c.save('error-unknown-theater-sessions', f'/sessions/city/{CITY}/theater/99999999/partnership/{p}', expect=204)
        c.save('error-unknown-event-sessions', f'/sessions/city/{CITY}/event/99999999/partnership/{p}', expect=204)
        # The API ignores an unknown partnership and answers with the default lists.
        c.save('unknown-partnership-is-ignored', f'/templates/nowplaying/{CITY}/partnership/no-such-partner-xyz')
        c.save('passport-promotion', '/passport-promotion')
        with open(os.path.join(work, 'index.json'), 'w', encoding='utf-8') as f:
            json.dump({
                'capturedAt': datetime.datetime.now(datetime.timezone.utc).isoformat(timespec='seconds'),
                'base': BASE, 'city': CITY, 'partnership': PARTNER, 'theater': THEATER,
                'eventId': film_id, 'eventUrlKey': film_key, 'eventWithTrailersId': with_trailers['id'],
                'sessionId': session['id'], 'trimmedTo': KEEP,
                'note': 'Lists are trimmed recursively; raw/*.json.gz are the untrimmed responses.',
                'responses': c.index,
            }, f, ensure_ascii=False, indent=2)
            f.write('\n')
        # Keep the README; replace everything else.
        readme = os.path.join(target, 'README.md')
        if os.path.exists(readme):
            shutil.copy(readme, os.path.join(work, 'README.md'))
        if os.path.exists(target):
            shutil.rmtree(target)
        os.rename(work, target)
    finally:
        if os.path.exists(work):
            shutil.rmtree(work)


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('Usage: python3 bin/capture-api-fixtures.py tests/Fixtures/IngressoApi')
    main(sys.argv[1])
