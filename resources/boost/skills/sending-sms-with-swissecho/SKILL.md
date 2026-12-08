---
name: sending-sms-with-swissecho
description: Sends SMS, WhatsApp, voice, Slack and Telegram messages from a Laravel application with the swissecho package (tekkenking/swissecho), which routes each text by country ("place") across Termii, Twilio, Vonage, Nigeria Bulk SMS, Route Mobile, SMS Broadcast, TNZ, Montnets, Wirepick, Textng.xyz voice, and Meta's WhatsApp Cloud API. Use when adding or changing SMS or WhatsApp notifications, login or one-time codes by text, per-country gateway routing, sender IDs, swissecho configuration or `.env` values, AfterSend listeners, delivery-report webhooks, or tests that involve any of these.
---

# Sending SMS and WhatsApp with Swissecho

## 1. Read the Installed README First

This skill covers the patterns and the traps. The README is the full reference for the version this application has installed: every gateway, every environment variable, every method, and the current limits. Read it before writing code:

```
vendor/tekkenking/swissecho/README.md
```

Never guess swissecho methods, and never copy them from the Rust crate or the Go package of the same name: those are different APIs. If a method is not in the installed README, it doesn't exist in this version.

## 2. Setup

1. `composer require tekkenking/swissecho`. The service provider and the `Swissecho` facade register themselves.
2. Add the settings to `.env` and `.env.example`. Leave secret values empty in `.env.example`:

   ```dotenv
   SWISSECHO_ENABLED=false
   SWISSECHO_DEFAULT_PLACE=
   SWISSECHO_SENDER=MyShop
   NIGERIANBULKSMS_USERNAME=
   NIGERIANBULKSMS_PASSWORD=
   ```

   - While `SWISSECHO_ENABLED` is not `true`, nothing is sent. Each message, text included, is written to `storage/logs/swissecho_mock.log` and reported as a success with `mocked` true. Tell the user it must be `true` in production. Otherwise the feature looks finished, nobody receives a text, and one-time codes end up in a log file.
   - Set `SWISSECHO_DEFAULT_PLACE` only when every user without a place of their own is in that one country. A recipient with no place is sent with the default place's dialling code and gateway, so a default of `nga` sends a foreign number written without `+` to Nigeria. Leave it empty to have none; a send with no place then throws a `SwissechoException`.
   - Termii, Route Mobile and SMS Broadcast refuse to send without a sender ID, and swissecho throws before sending, even with sending off. Only Termii (`TERMII_SENDER_ID`), Route Mobile (`ROUTEMOBILE_SENDER_ID`), Twilio (`TWILIO_FROM`) and Vonage (`VONAGE_FROM`) have a sender variable of their own; every other gateway uses `SWISSECHO_SENDER` or the message's `->sender()`.
   - Twilio, Vonage, TNZ and WhatsApp check their credentials before mock mode takes over, so with sending off they still throw when theirs are empty. Put placeholder values in a developer's `.env` for these gateways, never real ones. Other gateways' empty credentials don't matter until sending is on.
   - Each gateway a place uses needs its own credentials: with the built-in places, Nigeria goes through Nigeria Bulk SMS and Ghana and Kenya through Wirepick. Route Mobile, SMS Broadcast, Montnets and Wirepick also need their `*_URL` variable, because the config has no default for them; without it every live send fails. Termii defaults to its shared URL, but Termii shows each account its own base URL on the dashboard: set `TERMII_URL` to that. Get the variable names from the README's Environment Variables section; don't invent them.
3. In `phpunit.xml`, add `<env name="SWISSECHO_ENABLED" value="false"/>` next to the other `<env>` lines. Otherwise a developer's `.env` with sending on and real credentials makes the test suite send real, billed texts.
4. Publish the config only to add places or gateways: `php artisan vendor:publish --tag=swissecho-config`.

## 3. Notifications (the Usual Path)

Create the notification with `php artisan make:notification LoginCode`. The channel is `'swissecho'`, and each route has its own `to{Route}()` method:

```php
use Illuminate\Notifications\Notification;
use Tekkenking\Swissecho\SwissechoMessage;

class OrderShipped extends Notification
{
    public function via(object $notifiable): array
    {
        //Skip users swissecho can't reach, instead of throwing.
        return $notifiable->phone && $notifiable->routeNotificationPlace() ? ['swissecho'] : [];
    }

    public function swissechoRoutes(object $notifiable): array
    {
        return ['sms'];
    }

    public function toSms(object $notifiable): SwissechoMessage
    {
        return (new SwissechoMessage())->line('Your order has shipped.');
    }
}
```

- **Always define `swissechoRoutes()`.** Without it, every `to{Route}()` method the notification has is used, so adding a `toVoice()` later also places a voice call.
- **Guard `via()`.** A user with no number makes the send throw `Notification: Invalid phone number`, which fails the whole `notify()` call, or the queued job.
- The number comes from the model's `phone` attribute when it isn't null, otherwise from `routeNotificationPhone()`. If the app keeps the number elsewhere, define `routeNotificationPhone()` and guard `via()` with it instead of `phone`.

The model says which place it is in with `routeNotificationPlace()`, which must return a place code configured for the route, such as `nga`. Map however the app stores countries (here, ISO codes in a `country` column), and return null for a country you don't send to, so the guard above skips it:

```php
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    /** The ISO country codes users are stored with, mapped to swissecho places. */
    private const SMS_PLACES = ['NG' => 'nga', 'GH' => 'gha', 'KE' => 'ken', 'AU' => 'aus', 'NZ' => 'nzl'];

    public function routeNotificationPlace(): ?string
    {
        return self::SMS_PLACES[strtoupper((string) $this->country)] ?? null;
    }
}
```

When users get WhatsApp too, add `'whatsapp'` to `swissechoRoutes()` and a `toWhatsapp()` method. The `whatsapp` and `voice` routes have only `nga` built in, so a user in any other place makes those sends throw until the app adds the place (section 5).

## 4. Waiting for the Gateway, or Queueing

A gateway's refusal is never an exception. It comes back as a `SendResult` with `success` false, so how a send is made decides whether anyone learns about it:

- **A queued notification** (`implements ShouldQueue`) keeps the response fast, but a refusal is lost: the job still finishes as done, isn't retried, and never reaches `failed_jobs`. Use it for receipts, alerts and reminders, and listen for `AfterSend` (section 7) to log refusals.
- **When the user is waiting for the text**, such as a login code, send it directly and check the result, so you can show them an error they can act on. `makeNotifiable()` takes the number and place from the model:

```php
use Tekkenking\Swissecho\SwissechoMessage;

if (! $user->phone || ! $user->routeNotificationPlace()) {
    return back()->withErrors(['phone' => 'Add a mobile number first.']);
}

$result = swissecho()
    ->makeNotifiable($user)
    ->route('sms', fn (SwissechoMessage $ms) => $ms->line("Your login code is {$code}"))
    ->go();

if (! $result->success) {
    logger()->warning('Login code not sent', ['gateway' => $result->gateway, 'reason' => $result->errorMessage]);

    return back()->withErrors(['phone' => 'We could not send your code. Please try again shortly.']);
}
```

- A text that costs money per request, such as a login code, needs a rate limit on its route (`->middleware('throttle:3,1')`), or it invites SMS-pumping fraud.
- `success` means the gateway accepted the text, not that the phone got it. Delivery reports come through the webhooks in the README.

## 5. Places and Routing

A place is a short code that carries a dialling code and, optionally, its own gateway. Built in:

| Route | Places (gateway) |
| --- | --- |
| `sms` | `nga` (nigerianbulksms), `gha` and `ken` (wirepick), `aus` (smsbroadcast), `nzl` (tnz) |
| `whatsapp` | `nga` (the route's default, directwhatsapp) |
| `voice` | `nga` (textngxyz) |

Add or change places in the published `config/swissecho.php`, under each route's `places`:

```php
'usa' => ['gateway' => 'twilio', 'phonecode' => '1'],
'gbr' => ['gateway' => 'vonage', 'phonecode' => '44'],
```

Each choice goes from the most specific setting to the least:

| Choice | Order |
| --- | --- |
| Place | the message's `->place()` → the model's `routeNotificationPlace()` → `SWISSECHO_DEFAULT_PLACE` |
| Gateway | `->gateway()` on the message or the send → the place's gateway → `SWISSECHO_SMS_GATEWAY` (default `termii`) |
| Sender | the message's `->sender()` → the model's `routeNotificationSmsSender()` → the gateway's own sender variable → `SWISSECHO_SENDER` |

If the model stores countries some other way (names, dialling codes), map them in `routeNotificationPlace()`. Don't add a place per spelling. A place or gateway name that isn't configured throws a `SwissechoException` at send time, naming the ones that are.

Pass numbers exactly as users typed them (`0803 123 4567`, `+234 803 123 4567`). Swissecho formats each one for its place. Don't strip or prefix numbers yourself. A number from another country must be written with `+`, or the place's dialling code is put in front of it.

## 6. Sending Without a Notification

```php
$result = swissecho()->route('sms', fn (SwissechoMessage $ms) => $ms
    ->to('0412 345 678')
    ->place('aus')
    ->line('Your order has shipped'))->go();
```

- `swissecho()`, the `Swissecho` facade and `app('swissecho')` each give a fresh sender; build one send on it and call `go()`.
- Several numbers go in one string separated by commas, or as an array. Twilio, Vonage, WhatsApp and voice make one request per number: `$result->success` is true only when every request was accepted, and `$result->results` holds each one's own result.
- `swissecho()->quick($number, $text)` sends on the default route and place.
- A `SwissechoException` means nothing was sent: no place, an unknown gateway, a missing credential or sender, or no number or text. Don't catch it to hide it; it names what to set.

## 7. Watching Sends

`Tekkenking\Swissecho\Events\AfterSend` is dispatched after every request, mock sends included. Use it to log refusals from queued notifications:

```php
use Tekkenking\Swissecho\Events\AfterSend;

Event::listen(function (AfterSend $event) {
    if ($event->result->failed()) {
        logger()->warning('Text refused', [
            'gateway' => $event->result->gateway,
            'code' => $event->result->errorCode,
            'reason' => $event->result->errorMessage,
            'identifier' => $event->identifier,
        ]);
    }
});
```

Don't log `$event->insightPayload` with `SWISSECHO_REDACT_SECRETS=false`: it then holds the gateway's credentials.

## 8. Testing

- **Most tests:** check that the notification was sent, with `Notification::fake()`. Nothing reaches swissecho:

  ```php
  Notification::fake();

  $user->notify(new LoginCode('4821'));

  Notification::assertSentTo($user, LoginCode::class, fn (LoginCode $n, array $channels) =>
      $channels === ['swissecho'] && $n->toSms($user)->message === 'Your login code is 4821');
  ```

  A `SwissechoMessage` keeps its text in the `message` property, with each `line()` joined by a newline.

- **Checking where a text goes:** keep sending off and fake `AfterSend`. In mock mode the event still carries the number, gateway and text, and the request the gateway would have received:

  ```php
  use Tekkenking\Swissecho\Events\AfterSend;

  Event::fake([AfterSend::class]);

  $this->actingAs($user)->post('/login/code')->assertRedirect();

  Event::assertDispatched(AfterSend::class, fn (AfterSend $e) =>
      $e->result->to === ['2348031234567']
      && $e->result->gateway === 'nigerianbulksms'
      && str_contains($e->formattedResponse['body'], 'Your login code is'));
  ```

- A queued notification runs at once in tests, because Laravel's `phpunit.xml` sets `QUEUE_CONNECTION=sync`, so `AfterSend` is dispatched before `notify()` returns.
- **Testing the "could not send" path:** mock mode always succeeds, so make `swissecho()` return a refusal. This replaces direct sends made with `swissecho()` or the facade, not notifications:

  ```php
  use Tekkenking\Swissecho\SendResult;
  use Tekkenking\Swissecho\Swissecho;

  $this->app->bind('swissecho', fn () => new class extends Swissecho {
      public function go(): mixed
      {
          return new SendResult(success: false, errorCode: '400', errorMessage: 'Sender ID not registered', gateway: 'nigerianbulksms');
      }
  });

  $this->actingAs($user)->post('/login/code')->assertSessionHasErrors('phone');
  ```

- `$e->result->to` is a list of formatted numbers, except on Twilio, Vonage, WhatsApp and voice, which make one request per number: there it is the one number, as a string.
- `Http::fake()` doesn't see swissecho: gateways send with cURL, not Laravel's HTTP client. Don't write tests that expect it to.
- With sending off, a test that uses Twilio, Vonage, TNZ or WhatsApp still needs placeholder credentials, set in the test with `config([...])` or in `phpunit.xml`. Never put real credentials in tests or fixtures.

## 9. Limits to Tell the User About

- No gateway has been tested against a live provider account yet. Advise one real test message per gateway before relying on it.
- Queued notifications are never retried after a refusal, a timeout or a server error, and never fail the job.
- WhatsApp free text reaches only people who messaged the business in the last 24 hours. For anyone else, set `WHATSAPP_TEMPLATE_NAME` to an approved template; the text becomes its one body parameter.

Don't promise features beyond these. Check the README's Provider Test Status section for the installed version.
