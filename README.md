# XAuth (`xauth-pmmp`)

> [!CAUTION]
> **Experimental Software Notice**
>
> `xauth-pmmp` v2.0 is a rewrite of XAuth designed to operate as a thin PocketMine-MP 5 client plugin for the centralized [`xauthd`](https://github.com/xauth-ecosystem/xauthd) authentication daemon over gRPC.
>
> - **Requires a custom PHP binary** with `ext-grpc` and `ext-protobuf` enabled.
> - Backward compatibility with v1.x local SQLite/MySQL storage is **not** provided; accounts, password hashes, brute-force lockouts, TOTP secrets, and sessions live in `xauthd`.

PocketMine-MP 5 authentication plugin powered by the centralized [`xauthd`](https://github.com/xauth-ecosystem/xauthd) Rust daemon.

## Architecture

Instead of storing passwords or running database queries inside PocketMine-MP, `xauth-pmmp` delegates security-critical logic to `xauthd` via gRPC (`proto/xauth.proto`) while managing in-game player protection locally:

- **`xauthd` (Central Core):** User accounts, Argon2id/Bcrypt password hashing, dynamic `[auth_flow]` chains, TOTP 2FA, rate limiting, session JWT validation (`ValidateSession`), and OAuth2/OIDC web flows.
- **`xauth-pmmp` (Game Server Plugin):** Player state protection (inventory/effects/gamemode/teleport), movement/chat/action restrictions, forms & titles, ScoreHud/PlaceholderAPI integration, WaterdogPE/GeoIP checks, and custom in-game steps (e.g. `captcha`) via gRPC `ProcessAuthStep` and the persistent `ConnectServer` stream.

## Prerequisites

1. **Running `xauthd` daemon:** Set up and start [`xauthd`](https://github.com/xauth-ecosystem/xauthd) (`grpc_address`, `templates/`, database).
2. **PocketMine-MP PHP binary with `grpc` and `protobuf`:**
   Standard prebuilt PocketMine-MP PHP binaries do **not** include `ext-grpc` or `ext-protobuf`. Server owners must compile PHP (or install PECL extensions matching their ZTS PHP build) with:
   - `extension=grpc.so`
   - `extension=protobuf.so`
   Verify with:
   ```bash
   ./bin/php7/bin/php -m | grep -E 'grpc|protobuf'
   ```
3. **Composer dependencies:** `grpc/grpc`, `google/protobuf`, and `sof3/await-generator` (plus Poggit virions `libFormAPI` and `libLanguage` if building from source).

## Installation

1. Clone or download `xauth-pmmp` into your server's plugin workspace (e.g. with DevTools / FolderPluginLoader, or package into a `.phar` with `vendor/` included).
2. Install Composer dependencies inside the plugin directory:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Start your PocketMine-MP server once to generate `plugin_data/XAuth/config.yml`, then stop it.
4. Edit `plugin_data/XAuth/config.yml` to point to your `xauthd` instance:
   ```yaml
   xauthd:
     grpc_address: "127.0.0.1:50051"
     server_id: "pmmp-1"
     tls_ca_cert: ""
     request_timeout_seconds: 5
     reconnect_interval_seconds: 5
     auto_login_enabled: true
     auto_complete_unhandled_steps: false
   ```
5. Make sure `xauthd`'s gRPC port (`50051`) is firewalled or bound to a private network — only trusted game servers should be able to reach it.
6. Start the server. On startup, the plugin verifies `ext-grpc`, `ext-protobuf`, and `Grpc\BaseStub`, then opens a background `ConnectServer` stream (`SERVER_START`).

## Configuration Split (`xauthd.toml` vs `config.yml`)

| Responsibility | Where to Configure |
| --- | --- |
| Database (`sqlite` / `mysql` / `postgres`), password hashing, rate limiting, TOTP requirement, `register_chain` / `login_chain`, session IP check (`strict` / `subnet` / `off`) | `xauthd.toml` |
| `xauthd` gRPC endpoint & `server_id`, auto-login local token cache, login timeout, forms/titles, restrictions, safe teleport, player visibility, GeoIP, WaterdogPE fix | `plugin_data/XAuth/config.yml` |

Local auto-login session tokens are cached in `plugin_data/XAuth/sessions.json` and validated against `xauthd` via `ValidateSession(session_token, ip_address)` on join.

## Commands & Permissions

| Command | Description | Permission | Default |
| --- | --- | --- | --- |
| `/register <password> <confirm>` | Complete the `register` step in `xauthd` | `xauth.command.register` | `true` |
| `/login <password>` | Complete the `password` step in `xauthd` | `xauth.command.login` | `true` |
| `/totp <code>` | Complete the `totp` 2FA step in `xauthd` | `xauth.command.totp` | `true` |
| `/logout` | End the session on `xauthd` and re-enter auth flow | `xauth.command.logout` | `true` |
| `/xauth help` | Show admin subcommands | `xauth.command.admin` | `op` |
| `/xauth lookup <player>` | Query player status from `xauthd` (`GetPlayerInfo`) | `xauth.command.admin` | `op` |
| `/xauth forcepasswordchange <player>` | Trigger `ForcePasswordChange` in `xauthd` | `xauth.command.admin` | `op` |
| `/xauth status <list\|end> [player]` | Inspect or end an online player's session | `xauth.command.admin` | `op` |
| `/xauth reload` | Reload `config.yml` and refresh visibility | `xauth.command.admin` | `op` |

> [!NOTE]
> Password resets and account unbans are managed centrally via `xauth-core admin reset-password` and `xauth-core admin unban` on the `xauthd` host.

## Developer API

### Custom Authentication Steps (`xauthd` Chains)

When `xauthd.toml` defines a custom step in `register_chain` or `login_chain` (for example `captcha`), `xauthd` returns `next_action = "require_captcha"`. `xauth-pmmp` looks up a registered `AuthenticationStep` with `getId() === 'captcha'`.

```php
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\Steps\AuthenticationStep;
use ChernegaSergiy\XAuth\Main as XAuthMain;
use pocketmine\player\Player;

class CaptchaStep implements AuthenticationStep {

    public function __construct(private XAuthMain $xauth) {}

    public function getId(): string {
        return 'captcha';
    }

    public function start(Player $player): void {
        $player->sendMessage("§eComplete the captcha to continue!");
        // After the player passes the check, call $this->complete($player).
    }

    public function complete(Player $player): void {
        // Sends step_type="captcha_complete" to xauthd ProcessAuthStep
        $this->xauth->getContainer()?->getAuthenticationFlowManager()->completeStep($player, $this->getId());
    }

    public function skip(Player $player): void {
        $this->xauth->getContainer()?->getAuthenticationFlowManager()->skipStep($player, $this->getId());
    }
}
```

Register the step in your plugin's `onEnable()`:

```php
$xauth = $this->getServer()->getPluginManager()->getPlugin("XAuth");
if ($xauth instanceof \ChernegaSergiy\XAuth\Main) {
    $xauth->getContainer()?->getAuthenticationFlowManager()->registerAuthenticationStep(new CaptchaStep($xauth));
}
```

### Dynamic OAuth2 Scopes (`FetchScopesEvent`)

When `xauthd` receives an HTTP `GET /user` request containing custom scopes (such as `economy:balance` or `guilds:name`), it pushes a `FETCH_SCOPES` command over `ConnectServer`. Listen to `FetchScopesEvent` to populate values before `xauth-pmmp` replies with `SCOPE_DATA_RESPONSE`:

```php
use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use pocketmine\event\Listener;

class EconomyScopeListener implements Listener {

    public function onFetchScopes(FetchScopesEvent $event): void {
        if ($event->hasRequestedScope('economy:balance')) {
            $event->setScopeValue('economy:balance', 1500.50);
        }
    }
}
```

### Regenerating gRPC Stubs

If `proto/xauth.proto` changes in `xauthd`, copy the updated proto into `proto/xauth.proto` and regenerate PHP message classes under `src/`:

```bash
protoc --php_out=src --proto_path=proto proto/xauth.proto
```

### Dispatched Events

- `ChernegaSergiy\XAuth\Domain\Event\PlayerPreAuthenticateEvent` (cancellable)
- `ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticateEvent`
- `ChernegaSergiy\XAuth\Domain\Event\PlayerRegisterEvent`
- `ChernegaSergiy\XAuth\Domain\Event\PlayerDeauthenticateEvent`
- `ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticationFailedEvent`
- `ChernegaSergiy\XAuth\Domain\Event\PlayerAuthActionEvent` (cancellable)
- `ChernegaSergiy\XAuth\Domain\Event\PlayerStateSaveEvent`
- `ChernegaSergiy\XAuth\Domain\Event\PlayerStateRestoreEvent` (cancellable)
- `ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent`

## ScoreHud & PlaceholderAPI

- **ScoreHud tags:** `{xauth.is_authenticated}`, `{xauth.authenticated_players}`, `{xauth.unauthenticated_players}`
- **PlaceholderAPI:** `%xauth_is_authenticated%`, `%xauth_authenticated_players%`, `%xauth_unauthenticated_players%`

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). Please note that this is a custom license. See the [LICENSE](LICENSE) file for details.
