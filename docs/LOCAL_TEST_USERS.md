# Local test users (Collision Clean)

**Only for local development.** Do not use these passwords in production.

Default password for all seeded `@collision.local` accounts:

```text
Test123!
```

Also:

| Email | Password | Role |
|-------|----------|------|
| `pecabegd@gmail.com` | `TempPass123!` | superadmin |

## By role

| Role | Email | Password |
|------|-------|----------|
| superadmin | `superadmin1@collision.local` | `Test123!` |
| superadmin | `superadmin2@collision.local` | `Test123!` |
| admin | `admin1@collision.local` | `Test123!` |
| admin | `admin2@collision.local` | `Test123!` |
| koordinator | `koordinator1@collision.local` | `Test123!` |
| koordinator | `koordinator2@collision.local` | `Test123!` |
| tehnicki | `tehnicki1@collision.local` | `Test123!` |
| tehnicki | `tehnicki2@collision.local` | `Test123!` |
| izvrsni | `izvrsni1@collision.local` | `Test123!` |
| izvrsni | `izvrsni2@collision.local` | `Test123!` |
| rukovodilac | `rukovodilac1@collision.local` | `Test123!` |
| rukovodilac | `rukovodilac2@collision.local` | `Test123!` |
| nabavka | `nabavka1@collision.local` | `Test123!` |
| nabavka | `nabavka2@collision.local` | `Test123!` |
| projektant | `projektant1@collision.local` | `Test123!` |
| projektant | `projektant2@collision.local` | `Test123!` |
| saradnik | `saradnik1@collision.local` | `Test123!` |
| saradnik | `saradnik2@collision.local` | `Test123!` |
| investitor | `investitor1@collision.local` | `Test123!` |
| investitor | `investitor2@collision.local` | `Test123!` |

## How to (re)seed

```bash
php artisan db:seed --class=LocalTestUsersSeeder
```

Safe to re-run: updates password/role for the listed emails (`firstOrNew` + `syncRoles`).
