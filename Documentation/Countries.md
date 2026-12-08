# Countries

View Tracker stores no country on its own. Two free add-ons fill the column
`country` with an ISO 3166-1 alpha-2 code, such as `DE`, `US`, or `FR`. Both
listen to `EnrichTrackingDataEvent` and need no change to View Tracker.

| Add-on | Source of the Country | Repository |
|---|---|---|
| View Tracker CDN Country | country header set by the CDN | [github.com/b13/view-tracker-cdn-country](https://github.com/b13/view-tracker-cdn-country) |
| View Tracker GeoIP | client IP address, looked up in a local MaxMind GeoLite2 database | [github.com/b13/view-tracker-geoip](https://github.com/b13/view-tracker-geoip) |

Both require TYPO3 v13.4 or v14, PHP 8.2 or newer, and `b13/view-tracker` 1.0
or newer. View Tracker shows no country in the Page module; the Countries
widget comes with View Tracker Pro.

## View Tracker CDN Country

```bash
composer require b13/view-tracker-cdn-country
```

It reads the country from the first of these request headers that holds a
valid two-letter code:

| CDN | Header |
|---|---|
| Cloudflare | `CF-IPCountry` |
| Fastly | `X-Country-Code` (set it yourself in VCL: `set req.http.X-Country-Code = client.geo.country_code;`) |
| AWS CloudFront | `CloudFront-Viewer-Country` (add it to the origin request policy) |

Cloudflare's pseudo codes `XX` (unknown) and `T1` (Tor) are ignored. No IP
address is involved.

**Only trust the header behind the CDN.** If the origin server is reachable
directly, anyone can send `CF-IPCountry: XY` and choose the country that gets
counted. Lock the origin down to your CDN, and read only the header your CDN
sets:

```php
// config/system/additional.php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['view_tracker_cdn_country']['headers'] = ['CF-IPCountry'];
```

## View Tracker GeoIP

```bash
composer require b13/view-tracker-geoip
```

It looks up the visitor's IP address in the GeoLite2 country database on your
own server. The IP address is not stored and not sent anywhere. The database
is downloaded by `b13/magnets`, which Composer installs with it.

1. Create a free GeoLite account at MaxMind and generate a license key. Keep
   it out of version control, for example in an environment variable.
2. Configure TYPO3:

   ```php
   // config/system/additional.php
   $GLOBALS['TYPO3_CONF_VARS']['SYS']['GeoIPPath'] = \TYPO3\CMS\Core\Core\Environment::getVarPath() . '/geoip';
   $GLOBALS['TYPO3_CONF_VARS']['SYS']['GeoIPLicenceKey'] = getenv('MAXMIND_LICENSE_KEY');
   $GLOBALS['TYPO3_CONF_VARS']['SYS']['GeoIPSource'] = [
       'url' => 'https://download.maxmind.com/app/geoip_download?edition_id=###REMOTE_EDITION###&suffix=tar.gz',
       'headers' => [],
   ];
   ```

3. Download the database, and schedule the command, for example weekly:

   ```bash
   vendor/bin/typo3 geoip:lib:update
   ```

Behind a reverse proxy or load balancer, set `reverseProxyIP` (and, if needed,
`reverseProxyHeaderMultiValue`) in `$GLOBALS['TYPO3_CONF_VARS']['SYS']`.
Otherwise every view gets the country of the proxy. Private, loopback, and
reserved addresses are skipped. Without the database, views are counted
without a country, and one warning per PHP process is written to the TYPO3 log.

## Both Together

Both add-ons can be installed at the same time. CDN Country runs first; if it
finds a country, GeoIP skips its lookup. The CDN header is used where it
exists, and the local database is the fallback, for example on a staging
system without a CDN.

The installation details are in the README of each repository.
