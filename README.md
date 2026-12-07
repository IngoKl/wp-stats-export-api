# Stats Export API

One read-only REST endpoint for the statistics of different WordPress analytics plugins.

Currently supported sources: [WP Statistics](https://wp-statistics.com/) (`visitors`, `views`) and [Statify](https://wordpress.org/plugins/statify/) (`views`).

## Setup

1. Copy this folder to `wp-content/plugins/` and activate the plugin.
2. Go to **Settings → Stats Export API**, choose your sources and generate an API key.

## Usage

```bash
curl -H 'X-API-Key: KEY' 'https://example.com/wp-json/stats-export/v1/stats'
```

- With no parameters, the endpoint returns `today`, `yesterday`, `last_7_days`, `last_30_days`, `this_month`, `last_month`, `this_year`, `last_year` and `total`.
- `from` and `to` (`YYYY-MM-DD`) return a custom date range.
- `sources` limits the response to the listed sources, for example `wp-statistics,statify`.

## Adding a source

Extend `WPSEA_Provider` and register your class with the `wpsea_providers` filter:

```php
add_filter( 'wpsea_providers', function ( $providers ) {
    $providers['my-source'] = new My_Source_Provider();
    return $providers;
} );
```

## License

[MIT](LICENSE)
