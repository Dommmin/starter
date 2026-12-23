# Zdarzenia bezpieczeństwa

`App\Services\Security\SecurityEvents` zapisuje każde zdarzenie jako jeden wiersz JSON w kanale `security`
(`LOG_SECURITY_PATH`, domyślnie `storage/logs/security.json.log`) i wysyła alert przez istniejący `OpsAlerter`
(e-mail i webhook z deduplikacją). Nie zastępuje dziennika audytu: audyt zostaje historią zmian w bazie.

## Format (`context` wiersza, `schema_version` 1)

| Pole | Znaczenie |
| --- | --- |
| `event_id` | ULID |
| `type` | `App\Enums\SecurityEventType` |
| `severity` | wynika z typu: `high` albo `critical` |
| `outcome` | `success` / `failure` |
| `occurred_at` | UTC, ISO 8601 |
| `application_id` | `OPS_CLIENT_ID`, a bez niego slug `APP_NAME` |
| `environment`, `release_id` | `APP_ENV`, plik `RELEASE` |
| `correlation_id` | ID żądania z Nginx, w konsoli losowy na proces |
| `planned` | prawda do czasu `SECURITY_PLANNED_UNTIL` |
| `actor` | `{type: user|console|system, id}` |
| `details` | tylko identyfikatory, enumy i liczniki |

Bez e-maili, nazw, tokenów i treści wyjątków. `planned` tylko etykietuje: nie wycisza zdarzenia ani alertu.

## Zaimplementowane

| Typ | Źródło |
| --- | --- |
| `admin.created` | `CreateUser` z rolą uprzywilejowaną (patrz niżej) |
| `admin.role_changed` | `AssignUserRole`, gdy rola przed lub po jest uprzywilejowana; po commicie |
| `admin.mfa_disabled` | zdarzenie Fortify `TwoFactorAuthenticationDisabled` |
| `role.privileges_changed` | `SaveRole`, gdy rola z panelu zyskuje lub traci uprzywilejowane uprawnienie |
| `backup.failed` | `ops:check-backup`, plik `last-failure` nowszy niż ostatni sukces |
| `backup.stale` | `ops:check-backup` (alert jak dotąd `ops.backup.*`) |

Uprzywilejowana rola to taka, która ma `users.create`, `users.update`, `users.delete` lub `roles.manage`
(`PrivilegedPermissions`), także rola utworzona w panelu. Zdarzenie podaje ją jako `custom:<id>`, bo nazwa
to dowolny tekst. MFA jest raportowane dla każdej takiej roli.

Poza zakresem tej zmiany: passkeys, bezpośrednie zmiany w bazie
lub `tinker`. Te ostatnie może wykryć tylko kontrola z zewnątrz.

## Do dodania (projekt, nie ma w kodzie)

| Typ | Punkt podpięcia |
| --- | --- |
| `token.created` | tworzenie tokenu Sanctum |
| `data.exported` | eksport newslettera i treści; `planned=false`, próg liczby rekordów |
| `config.security_changed` | ustawienia operatora |
| `config.ai_changed` | zapis i usunięcie klucza dostawcy AI (dziś tylko audyt) |
| `ai.budget_exceeded` | `TokenBudget`, raz na miesiąc |
| `heartbeat.missing` | monitor zewnętrzny, nie aplikacja |
| `deploy.unverified` | recepta deployu, gdy suma artefaktu się nie zgadza |
| `integrity.changed` | suma plików wydania liczona timerem na hoście |

## Eksport poza host

Agent logów hosta (np. Vector) czyta tylko plik `security.json.log` i wysyła do magazynu, w którym aplikacja
ma prawo dopisywać, a nie kasować. Do czasu wdrożenia agenta kopią poza hostem jest alert e-mail/webhook.
Rotacja: dodać plik do `deploy/logrotate/starter`.

## Gdy przestaje działać sam monitoring

Alerty z aplikacji nie wykryją, że aplikacja, scheduler, poczta lub host nie działają.

1. Zewnętrzny monitor dostępności odpytuje `/up` i `/health/ready` (inny dostawca i inne konto niż host).
2. Dead man's switch: scheduler (`ops:heartbeat`) i backup (`BACKUP_PING_URL`, jest w `backup.sh`) pingują
   zewnętrzną usługę; brak pingu w oknie = alarm.
3. Raz w tygodniu `ops:weekly-report`; brak raportu w poniedziałek to incydent monitoringu.
4. Raz w miesiącu syntetyczny alert end-to-end (na stagingu: zmiana roli konta testowego) i potwierdzenie odbioru.
