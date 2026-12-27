{{--
    The page a tracked redirect to another site passes through (UAMS-Web/uams-statamic#106).

    The site's tag manager loads in the head, the script pushes one `outbound_redirect` event, and the
    visitor moves on when the tag manager reports the event sent, or after a second and a half without
    an answer. Without JavaScript the page moves on at once and nothing is counted.

    $target      the address the visitor is sent to
    $tagManager  the site's own tag manager markup, already rendered
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Redirecting</title>
    <noscript><meta http-equiv="refresh" content="0;url={{ $target }}"></noscript>
    {!! $tagManager !!}
</head>
<body>
    <p><a id="outbound-link" href="{{ $target }}">Continue to {{ parse_url($target, PHP_URL_HOST) }}</a></p>
    <script @isset($csp_nonce) nonce="{{ $csp_nonce }}" @endisset>
        (function () {
            var link = document.getElementById('outbound-link');
            var left = false;

            // The callback and the timer can both fire; only the first one moves the visitor
            function leave() {
                if (left) {
                    return;
                }

                left = true;
                window.location.replace(link.href);
            }

            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({
                event: 'outbound_redirect',
                // Without the query string, which can carry a visitor's own details
                outbound_url: link.origin + link.pathname,
                outbound_host: link.hostname,
                redirect_source: window.location.pathname,
                eventCallback: leave,
                eventTimeout: 1000
            });

            // A blocked or slow tag manager never calls back
            window.setTimeout(leave, 1500);
        })();
    </script>
</body>
</html>
