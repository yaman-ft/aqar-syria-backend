# Administration session security

The Filament panel uses Laravel's existing web guard. The panel session additionally binds the administrator's ID and the regenerated Laravel session ID to two server-side timestamps. Filament writes those timestamps only after its login flow succeeds, including the configured MFA challenge. Required enrollment is still enforced by Filament. A marketplace login alone cannot establish the panel binding.

| Environment variable | Default | Accepted values |
| --- | ---: | --- |
| `ADMIN_SESSION_IDLE_TIMEOUT` | 30 minutes | Integer from 1 to 30 |
| `ADMIN_SESSION_ABSOLUTE_TIMEOUT` | 1440 minutes | Integer from 1 to 1440 |
| `ADMIN_SESSION_WARNING_MINUTES` | 5 minutes | Integer from 1 to 5 |

Invalid values fall back to their documented defaults. A shorter Laravel session lifetime still applies. Changing these values in a deployment with cached configuration requires rebuilding the configuration cache.

The idle deadline is based on the last meaningful panel activity. Opening a protected panel page, changing Livewire state such as a filter, opening or submitting an action, sorting, and changing pages count. Plain Livewire refreshes, chart updates, notification broadcasts, private attachment fetches and platform API calls do not renew the idle deadline. The absolute deadline is based on the original successful panel login. Both deadlines are exclusive. A request at either deadline must reauthenticate.

The panel hides Remember me and discards a submitted remember flag before invoking Filament authentication. Sessions recalled from a remember cookie cannot satisfy the panel check. The guard logs out the current device and Laravel invalidates the bound session and regenerates CSRF state on expiry. This clears other web-guard state held in that same browser session. The marketplace's global session policy is configured independently. Administrative API consumers continue receiving a 403 when a current panel session is required.

On interactive expiry the panel redirects to login and displays a localized message. The countdown uses server deadlines and the browser's elapsed time. Successful meaningful Livewire interactions send the updated deadline to the rendered banner, with no warning polling. The banner is advisory and the server applies the policy independently.

Existing sessions established before this release have no timestamps and must sign in again. During rollout verify the sign-in flow, MFA enrollment and challenge, a private document download, and an expired Livewire submission using a disposable administrator.
