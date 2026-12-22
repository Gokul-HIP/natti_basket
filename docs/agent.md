TASK: Local http://127.0.0.1:8000 breaks when APP_URL is the https tunnel URL, because AppServiceProvider forces the https scheme for every request (URL::forceScheme). Trusted proxies already handle the tunnel correctly.

SAFETY: git status first. Preserve existing work. No commits. No migrations. Test only on naatibasket_test. No screenshots.

1. Remove the unconditional URL::forceScheme('https') safety net. Replace it with an explicit opt-in env flag FORCE_HTTPS (default false) so it only runs when FORCE_HTTPS=true and the app is not running in console/testing. Add FORCE_HTTPS to .env.example with a comment: leave false locally and when behind trusted proxies; set true only if a proxy does not send X-Forwarded-Proto.
2. Make sure that with APP_URL=https://... and TRUSTED_PROXIES=*, a direct local request to http://127.0.0.1:8000 generates http:// asset/route/Livewire URLs, and a request with X-Forwarded-Proto: https generates https:// URLs.
3. Tests: direct http request keeps http URLs; forwarded-https request via trusted proxy gives https; FORCE_HTTPS=true forces https. Run only the proxy tests plus W2/W3 and Pint.

REPORT (short): files changed, env flags, test and Pint results.