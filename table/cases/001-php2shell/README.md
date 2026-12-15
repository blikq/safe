# Case 001: PHP2Shell (`CVE-2026-109618`, `CVE-2026-109619`)

**Created:** 2026-12-13 | **Last Updated:** 2026-12-15 | **Status:** Active  
**Stack:** PHP (`8.4.26` -> `8.4.27`), Apache, MySQL 8.0, Docker | **Primary Focus:** Detection, Containment & Runtime Recovery

---

## Technical Breakdown

PHP2Shell is a vulnerability chain in the PHP C runtime built around two memory-corruption flaws that trigger **before application PHP code ever executes**:

- **`CVE-2026-109618` (OOM Corruption, CWE-416 / CWE-824):** Exhausting `memory_limit` mid-request (for example, during `multipart/form-data` parsing) interrupts request initialization. During cleanup, the runtime can touch uninitialized or freed pointers, leading to memory corruption and cross-request memory disclosure (such as leaking prior worker memory via `PHPSESSID`).
- **`CVE-2026-109619` (Stale Global State, CWE-416):** Abnormal fatal-error termination leaves dangling global pointers (including upload-progress session state) intact in a long-lived worker process. Subsequent requests handled by the same Apache worker can reuse that stale state, escalating to Remote Code Execution (RCE) as `www-data`.

Key defensive takeaways from the [CISA Advisory (2026-10-21): Critical Vulnerabilities in PHP Require Immediate Patching](https://www.cisa.gov/news-events/alerts/2026/10/21/critical-vulnerabilities-php-require-immediate-patching):

- **Patch immediately** to `php:8.4.27` (or the equivalent fixed minor release).
- **Compensating controls are temporary stopgaps only:** disabling `session.upload_progress.enabled` breaks common trigger chains but does not fix the underlying C runtime memory flaws.
- **Monitor both web and host layers:** look for unexpected `multipart/form-data` `POST` requests with `PHP_SESSION_UPLOAD_PROGRESS` hitting non-upload endpoints, alongside runtime alerts whenever `www-data` (UID 33) spawns child binaries.

---

## Phases

We execute and verify this playbook across five chronological phases. For a command-by-command explanation of every shell operation, see [BREAKDOWN.md](./BREAKDOWN.md).

### Phase 1: Scaffold the Lab and Capture the Vulnerable Baseline

Built an isolated vulnerable stack in [lab/](./lab/) ([docker-compose.yml](./lab/docker-compose.yml), [Dockerfile](./lab/Dockerfile), and [src/index.php](./lab/src/index.php)) running `php:8.4.26-apache` backed by `mysql:8.0`, then recorded the unpatched runtime configuration (`PHP Version => 8.4.26`, `memory_limit => 128M`, `session.upload_progress.enabled => On`) in [evidence/01-vulnerable-baseline.txt](./evidence/01-vulnerable-baseline.txt).

### Phase 2: Instrument Detection and Capture Telemetry (Primary Focus)

Instrumented two independent detection layers so exploitation attempts are caught both on the wire and at the Linux kernel level:

```text
  [HTTP Client]
        |  POST /index.php (multipart/form-data + PHP_SESSION_UPLOAD_PROGRESS)
        v
  +----------------------------------------------------------+
  |  Layer 1: Web Tier (Apache Forensic Access Log)          |
  |  controls/apache-logging.conf -> 99-forensic-log.conf    |
  |  Logs Content-Type -> evidence/02-web-detection.log      |
  +----------------------------------------------------------+
        |  (if RCE succeeds as www-data / UID 33)
        v
  +----------------------------------------------------------+
  |  Layer 2: Host Runtime (Linux auditd execve rule)        |
  |  auditctl -S execve -F uid=33 -k php2shell_exec          |
  |  Catches /bin/sh, id, whoami -> 03-runtime-detection.log |
  +----------------------------------------------------------+
```

- **Web Tier:** Mounted [controls/apache-logging.conf](./controls/apache-logging.conf) read-only into `/etc/apache2/conf-enabled/99-forensic-log.conf` to override the `combined` log format with `"%{Content-Type}i"`. Sent a benign `PHP_SESSION_UPLOAD_PROGRESS` multipart `POST` to `/index.php` and captured the resulting log entry in [evidence/02-web-detection.log](./evidence/02-web-detection.log).
- **Runtime Tier:** Loaded a host `auditd` syscall rule watching `execve` for UID 33 (`www-data`), simulated a shell spawn (`sh -c "id && whoami"`), and captured the `EXECVE` events tagged `key=php2shell_exec` in [evidence/03-runtime-detection.log](./evidence/03-runtime-detection.log).

### Phase 3: Containment (Isolate Without Destroying Evidence)

Before touching or stopping the compromised container, snapshotted volatile state from the host and severed network egress to cap blast radius while preserving forensic artifacts:

```text
  BEFORE CONTAINMENT                    AFTER CONTAINMENT
  [web] <---- lab_default ----> [db]    [web]   X   (disconnected)   [db]
   |                                     |
   +--> snapshot PIDs & inspect          +--> stays running for forensics
        04-triage-procs.txt                   cannot reach db:3306 or WAN
        04-triage-inspect.json
```

- Captured active Apache parent/worker PIDs in [evidence/04-triage-procs.txt](./evidence/04-triage-procs.txt) and full container metadata in [evidence/04-triage-inspect.json](./evidence/04-triage-inspect.json).
- Disconnected `lab-web-1` from `lab_default` via `docker network disconnect` and verified TCP connectivity to `db:3306` returned `isolated`.

### Phase 4: Apply the Interim Compensating Control

For environments that cannot patch `php:8.4.26` immediately, created [controls/99-hardening.ini](./controls/99-hardening.ini) (`session.upload_progress.enabled = Off` and `expose_php = Off`), mounted it into `/usr/local/etc/php/conf.d/99-hardening.ini`, recreated the `web` container, and verified both directives took effect on `8.4.26` in [evidence/05-compensating-control.txt](./evidence/05-compensating-control.txt).

### Phase 5: Eradication, Credential Rotation, and Clean Recovery

Destroyed the compromised container completely rather than restarting it, invalidated the exposed database credential, and rebuilt on a patched, least-privilege runtime:

```text
  1. Eradicate    : docker compose rm -sf web (wipe writable container layer)
  2. Rotate       : ALTER USER 'app_user'@'%' IDENTIFIED BY '<new_secret>'
                    (verified old password -> ERROR 1045 Access denied)
  3. Rebuild      : controls/docker-compose.hardened.yml
                    - php:8.4.27-apache (+ pdo_mysql)
                    - read_only: true + tmpfs (/tmp, /var/run/apache2, /var/lock/apache2)
                    - cap_drop: [ALL], cap_add: [NET_BIND_SERVICE, SETUID, SETGID]
                    - ro mounts: 99-hardening.ini + apache-logging.conf
  4. Verify       : GET / -> {"status":"ok","php_version":"8.4.27","upload_progress":false}
```

- Deployed the hardened override from [controls/docker-compose.hardened.yml](./controls/docker-compose.hardened.yml) alongside [lab/docker-compose.yml](./lab/docker-compose.yml).
- Captured final recovery proof in [evidence/06-recovery-verified.json](./evidence/06-recovery-verified.json).

---

## Artifacts & Directory Map

- [lab/](./lab/) - Reproducible vulnerable `php:8.4.26-apache` + `mysql:8.0` Compose stack and app entrypoint.
- [controls/](./controls/) - Forensic Apache log format ([apache-logging.conf](./controls/apache-logging.conf)), interim PHP hardening ([99-hardening.ini](./controls/99-hardening.ini)), and patched hardened Compose override ([docker-compose.hardened.yml](./controls/docker-compose.hardened.yml)).
- [evidence/](./evidence/) - All six lab-verified telemetry, triage, and recovery artifacts (`01` through `06`).
- [BREAKDOWN.md](./BREAKDOWN.md) - Plain-language walkthrough explaining every command used in Phases 1 through 5.

---

## Summary

This case reproduced a vulnerable `php:8.4.26-apache` + MySQL stack, instrumented dual-layer detection across Apache access logs and Linux `auditd` `execve` rules, isolated the container without destroying volatile triage data, validated an interim `php.ini` compensating control, and completed eradication and clean recovery onto a read-only, least-privilege `php:8.4.27-apache` container with rotated MySQL credentials.
