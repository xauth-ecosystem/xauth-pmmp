[![Stand With Ukraine](https://raw.githubusercontent.com/vshymanskyy/StandWithUkraine/main/banner-direct.svg)](https://stand-with-ukraine.pp.ua)

# XAuth (`xauth-pmmp`)

> [!CAUTION]
> **Experimental Software Notice**
>
> `xauth-pmmp` v2.0 is a rewrite of XAuth designed to operate as a thin PocketMine-MP 5 client plugin for the centralized [`xauthd`](https://github.com/xauth-ecosystem/xauthd) authentication daemon over gRPC.
>
> - **Requires a custom PHP binary** with `ext-grpc` and `ext-protobuf` enabled.
> - Backward compatibility with v1.x local SQLite/MySQL storage is **not** provided; accounts, password hashes, brute-force lockouts, TOTP secrets, and sessions live in `xauthd`.

[![Build](https://github.com/xauth-ecosystem/xauth-pmmp/actions/workflows/build.yml/badge.svg?branch=main)](https://github.com/xauth-ecosystem/xauth-pmmp/actions/workflows/build.yml)

PocketMine-MP 5 authentication plugin powered by the centralized [`xauthd`](https://github.com/xauth-ecosystem/xauthd) Rust daemon.

## Features

- **Centralized `xauthd` Authentication:** Delegates registration, login, and TOTP 2FA verification to `xauthd` over non-blocking gRPC calls without storing passwords or running local SQL queries in PocketMine-MP.
- **Auto-Login Sessions:** Caches `xauthd` session JWTs locally (`sessions.json`) and validates them on join via `ValidateSession` (with `xauthd` IP verification modes and ban/password-reset checks).
- **Dynamic Authentication Flows:** Follows `register_chain` and `login_chain` defined in `xauthd.toml`, and lets third-party PocketMine-MP plugins register custom `AuthenticationStep` handlers (e.g. captchas).
- **Real-Time Daemon Stream (`ConnectServer`):** Maintains a persistent background gRPC stream to handle instant `xauthd` commands (`KICK_PLAYER`, `SEND_MESSAGE`, `REQUIRE_REAUTH`) and resolve dynamic OAuth2 scopes via `FetchScopesEvent`.
- **Player Protection & Restrictions:** Saves and hides unauthenticated players' full state (inventory, armor, effects, health, XP, gamemode, safe-spawn teleport, visibility) and blocks configurable actions until login completes.
- **Forms & Titles UI:** Optional `libFormAPI` login, registration, and TOTP forms as well as customizable titles.
- **Admin Controls:** In-game `/xauth` commands for account lookup (`GetPlayerInfo`), forced password changes (`ForcePasswordChange`), online session management, and configuration reload.
- **Multi-language Support:** Per-locale ICU translations powered by `libLanguage` (`en_US`, `uk_UA`, `id_ID`).
- **[PlaceholderAPI](https://github.com/MohamadRZ4/Placeholder) Integration:** Display authentication status and online counts through placeholders.
- **ScoreHud Integration:** Show authentication, registration, lock status, and online player counts on scoreboards.
- **WaterdogPE & GeoIP Protection:** Handles real player IP and XUID behind WaterdogPE proxy, enforces concurrent IP join limits, and supports GeoIP whitelist/blacklist filtering.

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

### Regenerating gRPC Stubs

If `proto/xauth.proto` changes in `xauthd`, copy the updated proto into `proto/xauth.proto` and regenerate PHP message classes under `src/`:

```bash
protoc --php_out=src --proto_path=proto proto/xauth.proto
```

## Events

XAuth dispatches custom PocketMine-MP events under the `ChernegaSergiy\XAuth\Domain\Event` namespace so other plugins can react to authentication lifecycle changes, player state protection, and `xauthd` dynamic OAuth2 scope requests.

### PlayerPreAuthenticateEvent

Dispatched after `xauthd` completes the authentication chain (or validates an auto-login session), immediately before the player is marked authenticated and their state is restored. This event is **cancellable**. Calling `$event->disallow(?string $kickMessage = null)` cancels authentication, restores the player's saved state, and kicks them with the provided message.

> [!WARNING]
> While this event can be used for final pre-login checks, it is **not recommended** for adding new authentication steps (such as 2FA or captchas). For multi-step flows, configure the step in `xauthd.toml` (`[auth_flow]`) and register a custom `AuthenticationStep` instead.

**Methods & constants:**
- `$event->getPlayer(): Player`
- `$event->getLoginType(): string` — one of `PlayerPreAuthenticateEvent::LOGIN_TYPE_MANUAL` (`'manual'`), `LOGIN_TYPE_AUTO` (`'auto'`), or `LOGIN_TYPE_REGISTRATION` (`'registration'`)
- `$event->disallow(?string $kickMessage = null): void`
- `$event->getKickMessage(): ?string`

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerPreAuthenticateEvent;
use pocketmine\event\Listener;

class MyPreAuthenticateListener implements Listener {

    /**
     * @param PlayerPreAuthenticateEvent $event
     * @priority NORMAL
     */
    public function onPlayerPreAuthenticate(PlayerPreAuthenticateEvent $event): void {
        $player = $event->getPlayer();
        $loginType = $event->getLoginType(); // 'manual', 'auto', or 'registration'

        if ($player->getName() === "BlockedUser") {
            $event->disallow("§cYou are not allowed to enter this server.");
            return;
        }

        $player->sendMessage("§aAuthentication successful ({$loginType}). Finalizing your login...");
    }
}
```

### PlayerAuthenticateEvent

Dispatched after a player has been fully authenticated, their session token has been cached, their state has been restored, and visibility has been updated. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getLoginType(): string` — `'manual'`, `'auto'`, or `'registration'`

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticateEvent;
use pocketmine\event\Listener;

class MyAuthenticateListener implements Listener {

    /**
     * @param PlayerAuthenticateEvent $event
     * @priority NORMAL
     */
    public function onAuthenticate(PlayerAuthenticateEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("You have been authenticated via " . $event->getLoginType() . "!");
    }
}
```

### PlayerRegisterEvent

Dispatched when a player completes a registration flow on `xauthd` (right before `PlayerAuthenticateEvent`). This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerRegisterEvent;
use pocketmine\event\Listener;
use pocketmine\item\VanillaItems;

class MyRegisterListener implements Listener {

    /**
     * @param PlayerRegisterEvent $event
     * @priority NORMAL
     */
    public function onPlayerRegister(PlayerRegisterEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("Thanks for registering, " . $player->getName() . "!");

        $diamonds = VanillaItems::DIAMOND()->setCount(10);
        $player->getInventory()->addItem($diamonds);
        $player->sendMessage("§aYou received 10 diamonds as a welcome gift!");
    }
}
```

### PlayerAuthenticationFailedEvent

Dispatched when a player fails an authentication step on `xauthd` (for example, submitting an incorrect password, invalid TOTP code, or hitting an `xauthd` error status).

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getFailedAttempts(): int` — total failed attempts in the player's current authentication flow

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticationFailedEvent;
use pocketmine\event\Listener;

class MyAuthFailedListener implements Listener {

    /**
     * @param PlayerAuthenticationFailedEvent $event
     * @priority NORMAL
     */
    public function onPlayerAuthFailed(PlayerAuthenticationFailedEvent $event): void {
        $player = $event->getPlayer();
        $attempts = $event->getFailedAttempts();
        $player->getServer()->getLogger()->info(
            "Player {$player->getName()} failed an auth step (attempts: {$attempts})."
        );
    }
}
```

### PlayerAuthActionEvent

Dispatched when an unauthenticated player attempts to perform an action. This event is **cancellable**:
- For `ACTION_COMMAND`: dispatched when the command is not in `restrictions.allowed_commands`. **Cancelling** this event allows the command to proceed (useful for plugins implementing custom verification commands).
- For all other actions (`ACTION_MOVE`, `ACTION_CHAT`, etc.): dispatched when the corresponding `restrictions.*` option in `config.yml` is `true`. **Cancelling** this event blocks the underlying PocketMine-MP action.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getActionType(): string`

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthActionEvent;
use pocketmine\event\Listener;

class MyAuthActionListener implements Listener {

    /**
     * @param PlayerAuthActionEvent $event
     * @priority NORMAL
     */
    public function onPlayerAuthAction(PlayerAuthActionEvent $event): void {
        $player = $event->getPlayer();
        $actionType = $event->getActionType();

        // Example: Allow a custom command while unauthenticated
        if ($actionType === PlayerAuthActionEvent::ACTION_COMMAND) {
            $event->cancel();
            return;
        }

        // Example: Block chat even if restrictions.allow_chat is enabled
        if ($actionType === PlayerAuthActionEvent::ACTION_CHAT) {
            $event->cancel();
            $player->sendMessage("§cYou must be authenticated to chat!");
        }
    }
}
```

**Available `PlayerAuthActionEvent` action types:**
- `PlayerAuthActionEvent::ACTION_MOVE`
- `PlayerAuthActionEvent::ACTION_COMMAND`
- `PlayerAuthActionEvent::ACTION_CHAT`
- `PlayerAuthActionEvent::ACTION_BLOCK_BREAK`
- `PlayerAuthActionEvent::ACTION_BLOCK_PLACE`
- `PlayerAuthActionEvent::ACTION_INTERACT`
- `PlayerAuthActionEvent::ACTION_ITEM_USE`
- `PlayerAuthActionEvent::ACTION_DROP_ITEM`
- `PlayerAuthActionEvent::ACTION_PICKUP_ITEM`
- `PlayerAuthActionEvent::ACTION_INVENTORY_CHANGE`
- `PlayerAuthActionEvent::ACTION_INVENTORY_TRANSACTION`
- `PlayerAuthActionEvent::ACTION_CRAFT`
- `PlayerAuthActionEvent::ACTION_DAMAGE_RECEIVE`
- `PlayerAuthActionEvent::ACTION_DAMAGE_DEAL`

### PlayerDeauthenticateEvent

Dispatched when a player is deauthenticated — either via `/logout`, `/xauth status end <player>`, or when disconnecting from the server. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->isQuit(): bool` — `true` if triggered by player disconnect, `false` if logged out while online

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerDeauthenticateEvent;
use pocketmine\event\Listener;

class MyDeauthenticateListener implements Listener {

    /**
     * @param PlayerDeauthenticateEvent $event
     * @priority NORMAL
     */
    public function onDeauthenticate(PlayerDeauthenticateEvent $event): void {
        $player = $event->getPlayer();
        if (!$event->isQuit()) {
            $player->sendMessage("You have been deauthenticated.");
        }
    }
}
```

### PlayerStateSaveEvent

Dispatched when a player's state (inventory, armor, off-hand, effects, health, hunger, XP, gamemode, position) is captured before entering the unauthenticated protection state. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getState(): ChernegaSergiy\XAuth\Domain\Player\PlayerState` (read-only clone)

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerStateSaveEvent;
use pocketmine\event\Listener;

class MyStateSaveListener implements Listener {

    /**
     * @param PlayerStateSaveEvent $event
     * @priority NORMAL
     */
    public function onStateSave(PlayerStateSaveEvent $event): void {
        $player = $event->getPlayer();
        $player->getServer()->getLogger()->debug("Saved state for {$player->getName()}.");
    }
}
```

### PlayerStateRestoreEvent

Dispatched before a player's saved state is restored after authentication (or on quit). This event is **cancellable** — calling `$event->cancel()` skips restoring the saved state.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getState(): ChernegaSergiy\XAuth\Domain\Player\PlayerState`

```php
use ChernegaSergiy\XAuth\Domain\Event\PlayerStateRestoreEvent;
use pocketmine\event\Listener;

class MyStateRestoreListener implements Listener {

    /**
     * @param PlayerStateRestoreEvent $event
     * @priority NORMAL
     */
    public function onStateRestore(PlayerStateRestoreEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("Your inventory and state have been restored.");
    }
}
```

### FetchScopesEvent

Dispatched when `xauthd` receives an HTTP `GET /user` OAuth2 request containing custom scopes (such as `economy:balance` or `guilds:name`) and sends a `FETCH_SCOPES` command over the `ConnectServer` gRPC stream. Listeners populate the requested values via `setScopeValue()`, and `xauth-pmmp` immediately replies to `xauthd` with a `SCOPE_DATA_RESPONSE` event.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getRequestId(): string`
- `$event->getRequestedScopes(): string[]`
- `$event->hasRequestedScope(string $scope): bool`
- `$event->setScopeValue(string $scope, mixed $value): void`
- `$event->getResolvedData(): array<string, mixed>`

```php
use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use pocketmine\event\Listener;

class EconomyScopeListener implements Listener {

    /**
     * @param FetchScopesEvent $event
     * @priority NORMAL
     */
    public function onFetchScopes(FetchScopesEvent $event): void {
        if ($event->hasRequestedScope('economy:balance')) {
            $event->setScopeValue('economy:balance', 1500.50);
        }
        if ($event->hasRequestedScope('guilds:name')) {
            $event->setScopeValue('guilds:name', 'Warriors');
        }
    }
}
```

### Registering Event Listeners

Register your listener classes in your plugin's `onEnable()` method:

```php
$pluginManager = $this->getServer()->getPluginManager();
$pluginManager->registerEvents(new MyPreAuthenticateListener(), $this);
$pluginManager->registerEvents(new MyAuthenticateListener(), $this);
$pluginManager->registerEvents(new MyRegisterListener(), $this);
$pluginManager->registerEvents(new MyAuthFailedListener(), $this);
$pluginManager->registerEvents(new MyAuthActionListener(), $this);
$pluginManager->registerEvents(new MyDeauthenticateListener(), $this);
$pluginManager->registerEvents(new MyStateSaveListener(), $this);
$pluginManager->registerEvents(new MyStateRestoreListener(), $this);
$pluginManager->registerEvents(new EconomyScopeListener(), $this);
```

## Supported ScoreHud Tags

XAuth provides a set of tags for integration with ScoreHud, enabling the display of player authentication status and other relevant information.

The values for `is_authenticated`, `is_registered`, and `is_locked` can be customized in the language files (e.g., `plugin_data/XAuth/languages/en_US.yml`). By default, these return `Yes` or `No`.

The following tags are available:

| Tag | Description |
| --- | --- |
| `{xauth.is_authenticated}` | Returns "Yes" if the player is authenticated, otherwise "No". |
| `{xauth.is_registered}` | Returns "Yes" if the player is registered in `xauthd`, otherwise "No". |
| `{xauth.is_locked}` | Returns "Yes" if the player's account is banned/locked in `xauthd`, otherwise "No". |
| `{xauth.authenticated_players}` | Returns the number of authenticated players online. |
| `{xauth.unauthenticated_players}` | Returns the number of unauthenticated players online. |

**Example Usage in ScoreHud Configuration:**

```yaml
# Example ScoreHud configuration snippet
scoreboard:
  title: "§l§bMy Server"
  lines:
    - "§f"
    - "§eAuthenticated: §a{xauth.is_authenticated}"
    - "§eRegistered: §a{xauth.is_registered}"
    - "§eOnline Players: §b{online_players}/{max_players}"
    - "§eAuth Players: §b{xauth.authenticated_players}"
    - "§eUnauth Players: §b{xauth.unauthenticated_players}"
    - "§f"
```

## PlaceholderAPI Placeholders

XAuth provides a set of placeholders for integration with PlaceholderAPI, enabling the display of player authentication status and other relevant information. The following placeholders are available:

| Placeholder | Description |
| --- | --- |
| `%xauth_is_authenticated%` | Returns "Yes" if the player is authenticated, otherwise "No". |
| `%xauth_is_registered%` | Returns "Yes" if the player is registered, otherwise "No". |
| `%xauth_is_locked%` | Returns "Yes" if the player's account is locked, otherwise "No". |
| `%xauth_authenticated_players%` | Returns the number of authenticated players online. |
| `%xauth_unauthenticated_players%` | Returns the number of unauthenticated players online. |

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
