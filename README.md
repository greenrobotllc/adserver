Warning: I have not used this adserver for quite some time as I don't have enough impressions to warrant it. I hope to one day have enough ad impresions to use this project again.

## GreenRobot Open-source Adserver
This adserver rotates banner ads between AdSense/AdMob, LifeStreetmedia, and others based on RPM, and mediates rewarded video ads for games (see *Rewarded ads* below). For AdSense/AdMob and Lifestreetmedia, the RPM is automatically retrieved by the server using network APIs, for other networks you will have to edit the RPM yourself.

This adserver is for desktop sites and mobile web, as well as native mobile apps.  Specifically, I use it on a Facebook app, which is also accessible outside of the Facebook frame once you're logged in via Facebook connect.  It should also work fine on desktop or mobile web sites not using Facebook login.  For mobile apps, I have made some code available to work with the adserver. I am still working on this, including adding documentation.

For iOS: https://github.com/greenrobotllc/adserver-ios-sdk

For Android: https://github.com/greenrobotllc/adserver-android-sdk

![Rewarded zone with its waterfall and a test fill](sampleimages/rewarded-zone.png)

| Dashboard | Liberty network connection |
| --- | --- |
| ![Dashboard](sampleimages/dashboard.png) | ![Liberty network](sampleimages/liberty-network.png) |


## Status

Modernized in 2026: Laravel 13 / PHP 8.3+, AdSense Management API v2, all admin pages behind authentication,
encrypted provider credentials, tested serving path. MoPub support was removed (see below).

## Requirements

- PHP 8.3+ (8.5 tested) with `pdo_mysql` (or `pdo_sqlite`), `mbstring`, `openssl`, `curl`
- Composer 2
- MySQL 8 / MariaDB 10.6+ (SQLite works for development)
- Node.js 20+ and npm (only to build the admin CSS/JS)
- A web server pointing its document root at `public/` (nginx + php-fpm, Apache, Caddy, ...)

## Installation

**Coolify (recommended):** the repository includes a `docker-compose.yml` for Coolify's Docker Compose build pack
(app, queue worker, scheduler, MySQL). See [docs/coolify.md](docs/coolify.md). Manual install:

```bash
git clone https://github.com/greenrobotllc/adserver.git && cd adserver
composer install --no-dev --optimize-autoloader
cp .env.example .env            # then edit: APP_URL, DB_*, ADNETWORK_URL, ...
php artisan key:generate        # APP_KEY also encrypts stored provider credentials
php artisan migrate --force     # existing installs: migrates the old schema forward, no data loss
php artisan db:seed --force     # fresh installs only: reference rows + a "Default" zone
php artisan adserver:make-admin you@example.com   # prompts for a password (min. 12 chars)
npm ci && npm run build         # builds public/build (Bootstrap 5 + Chart.js via Vite)
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Make `storage/` and `bootstrap/cache/` writable by the web server user, serve over HTTPS
(`SESSION_SECURE_COOKIE=true`) and keep `APP_DEBUG=false` in production. If the app runs behind a
reverse proxy or load balancer, set `TRUSTED_PROXIES`.

Add the scheduler to cron so provider reports are imported hourly (`adserver:refresh-reports`):

```
* * * * * cd /path/to/adserver && php artisan schedule:run >> /dev/null 2>&1
```

Then sign in at `https://your-host/login`.

### Upgrading an existing (Laravel 6) install

1. Back up the database. Deploy the new code, run `composer install`, `npm ci && npm run build`.
2. Keep your old `APP_KEY` in `.env` (or generate one) and run `php artisan migrate --force`.
   Only additive migrations are applied (new `width`/`height` on `ad_zones`, sessions/cache/jobs tables, indexes).
3. Create your admin login with `php artisan adserver:make-admin you@example.com` (resets the password if the user exists).
4. Re-paste the Google OAuth client JSON under *Google API* (it is now stored encrypted in the database),
   delete the old `config/google_client_secrets.json`, then *Refresh Reports > Connect Google account*.
5. Generate a new token under *API Token* and update any client of the RPM API (old tokens no longer work).

### Try it locally with the network

With [adnetwork](https://github.com/greenrobotllc/adnetwork) checked out next to this repository, one
command starts both apps (network on :8001, adserver on :8002), seeds demo accounts, connects the adserver
to the network and creates a rewarded zone that fills from the network first and a house ad second:

```bash
git clone https://github.com/greenrobotllc/adserver
git clone https://github.com/greenrobotllc/adnetwork
cd adserver && ./scripts/dev-with-network.sh    # fresh demo data each run; --keep to keep it
```

Sign in at http://127.0.0.1:8002/login as `admin@example.com` / `password` and press *Request a test ad*.
Needs PHP 8.3+, Composer, Node and SQLite.

### Development

```bash
composer install && npm install
cp .env.example .env   # set APP_ENV=local, APP_DEBUG=true, DB_CONNECTION=sqlite, SESSION_SECURE_COOKIE=false
php artisan key:generate && php artisan migrate --seed
php artisan serve & npm run dev
php artisan test       # PHPUnit, in-memory SQLite
vendor/bin/pint        # code style
```

## Serving ads

- Web zones: `<script src="https://your-host/getad/{zoneId}"></script>` (the admin shows the snippet per zone).
- Native app zones: `GET https://your-host/getadmobile/{zoneId}` returns a JSON array
  `[{"id": 1, "type": "adsense", "weight": 0.6, "ad_unit_id": "..."}]` for the SDKs to pick from.

Both endpoints are public, CORS-enabled and never set cookies. Each request picks one ad of the zone at random,
weighted by RPM (weights are recalculated after each report refresh and whenever ads change).

## Rewarded ads (games on macOS, iOS, web)

A *rewarded zone* is what a game asks for when the player chooses to watch an ad for an in-game reward. Each zone
holds a waterfall of sources, tried in order until one has an ad:

1. **Liberty Ad Network**: asked server to server over your connection (1.5 s timeout, then the next source).
2. **House / cross-promotion ads**: a video or image you upload here, e.g. a trailer for another of your games.
3. **AdMob and other client SDK networks** (iOS/Android only): the app is told to show the network's ad itself. Never
   offered on macOS, where no major network has an SDK.

Zones can also order their sources by measured eCPM (revenue is imported from the network every hour by
`adserver:sync-rewarded`). The server measures viewing time itself, makes every impression single use, caps rewards per
device per day, signs a receipt for the client and optionally calls your game server with an HMAC-signed callback.

Games use the [LibertyAds SDK](https://github.com/greenrobotllc/liberty-ads-sdk): a Swift package for macOS, Mac
Catalyst and iOS, and a JavaScript module for web, Capacitor and WebView2 games. The protocol is in the SDK's
`docs/PROTOCOL.md`; the same client code works against this adserver or directly against a Liberty network.

```swift
LibertyAds.configure(serverURL: URL(string: "https://ads.example.com")!)
let ad = RewardedAd(unitID: "rz_…")          // the zone key from Rewarded Zones
try await ad.load()
if case .rewarded(let r) = try await ad.present() { coins += r.amount }
```

### Rewarded ads in three steps

1. **Connect.** *Liberty Network* → **Connect**. You go to the network
   ([adnetwork.greenrobot.com](https://adnetwork.greenrobot.com) by default; any Liberty network works), sign in or sign
   up, approve this adserver, and come back connected. No keys to copy: the network issues this adserver its own token,
   which you can revoke on either side.
2. **Set up a game.** *Rewarded Zones* → **Set up a game**: name, platform (macOS, iOS, Android, Windows, web), store URL
   and reward. This creates the app and a rewarded ad unit on the network through its API, and a rewarded zone here
   whose waterfall starts with that unit.
3. **Ship it.** Put the zone key (`rz_…`) in your game with the LibertyAds SDK. *Request a test ad* on the zone page
   shows which source fills.

The network reviews new apps before it serves them; until then (and whenever it has nothing) the zone falls back to
your house ads. The same connection powers the unit lists, the hourly rewarded revenue import and the banner RPM import.
Prefer keys? *Advanced: connect with an API key* still works.

### AdMob

On iOS and Android, AdMob rewarded units can sit in the same waterfall. Paste your Google OAuth client on *Google API*
(with the AdMob API enabled for that project), connect your Google account on the **AdMob** page, and add your AdMob
rewarded units to zones. Apps that run the Google Mobile Ads SDK receive them as client-side sources; Mac games never do,
since AdMob has no macOS SDK. Earnings are imported hourly so zones can order sources by eCPM. (The AdMob API cannot
create apps or ad units; create those in the AdMob console.)

## Providers

- **AdSense / AdMob**: RPM per ad unit and per country via the AdSense Management API v2 (OAuth).
  The OAuth redirect URI is `{APP_URL}/refresh` unless `GOOGLE_OAUTH_REDIRECT_URI` is set.
- **LifeStreet Media**: RPM via the LifeStreet reporting API (login stored encrypted).
- **Liberty**: the self-hosted [adnetwork](https://github.com/greenrobotllc/adnetwork), connected on the
  *Liberty Network* page (or `ADNETWORK_URL` + `ADNETWORK_API_KEY`). Banner ads are served as an iframe sized to the
  zone, and their RPM is imported hourly over the same connection. Installs that saved a key on the old dashboard
  card keep working.
- **Custom / other networks**: any HTML/JS with a manually maintained RPM, which can also be pushed through the
  token-authenticated API (`POST /api/custom-ads/{slug}/rpm`, see *API Token* in the admin).
- **MoPub**: MoPub was shut down by AppLovin in 2022. It has been removed from serving and from the admin UI.
  The `mopubs`, `mopub_zones` and `mopub_zone_reports` tables are left untouched.

## FAQ:
What is the route I am suppose to provide for the Adsense Oauth Callback when setting up the Google OAuth client? It is `/refresh` on your adserver's host, for example: https://yoursubdomain.greenrobot.com/refresh (shown on the *Google API* page).

## Contact / Security Bugs
You can use Github issues for regular bugs and feature requests. For security issues or if you have any questions you don't want to discuss publicly you can email me: andy@greenrobot.com

## Facebook Discussion Group
Join the discussion on Facebook about GreenRobot Adserver: https://www.facebook.com/groups/greenrobotadserver/

## Twitter Updates
Follow GreenRobot Adserver on Twitter: https://twitter.com/GRAdserver


## TODO

-Document iOS & Android banner SDK integration (rewarded ads are covered by the LibertyAds SDK)

-I would like to add Facebook Audience network to this adserver.

## Contributing

We take openness and inclusivity very seriously. To that end we have adopted the following code of conduct.

[Contributor Code of Conduct](CODE_OF_CONDUCT.md)




### Sponsored by GreenRobot LLC

**GreenRobot Sites:**

- [GreenRobot LLC Homepage](https://greenrobot.com) - GreenRobot LLC Homepage
- [Robot Designs](https://robots.greenrobot.com) - Check out thousands of robot designs
- [AI Careers](https://aicareers.greenrobot.com) - Find thousands of Artificial Intelligence and Machine Learning (AI/ML) careers. Updated every few hours with new jobs from VC funded companies.
- [Longevity](https://longevity.greenrobot.com) - Information, research and interactive tools focused on longevity.
- [Launch Day](https://launchday.greenrobot.com) - Get your site ready for launch with this collaborative marketing and tech validation check list.
- [Remote Dev Jobs](https://remotedevjobs.greenrobot.com) - Find thousands of Remote Developer/Engineer jobs. Updated every few hours with new jobs from VC funded companies.
- [Mental Health Lawyers](https://mentalhealthlawyers.greenrobot.com) - Directory of Mental Health Lawyers in the USA for involuntary commitment and guardianship issues.
- [3D Web Games](https://3dwebgames.com) - Discover 3D web games in this curated directory in the style of a video game store/Blockbuster.
- [3D Tank Battle](https://3dtankbattle.com) - Fun free tank survival game. No login or app required.
- [Cartoonify](https://cartoonify.greenrobot.com) - Turn Yourself Into A Cartoon for Free.
- [Job Search](https://jobsearch.greenrobot.com) - Discover jobs at portfolio companies backed by Venture Capitalists
- [Wizard Writer](https://wizardwriter.greenrobot.com) - Automatically write blog posts
- [Pirate Game](https://pirates.greenrobot.com) - Ahoy! Sail the high seas in this pirate game.
- [Open Space Game](https://openspace.greenrobot.com) - Explore space in this open source space game for iOS and Mac.


