# safe

Lab-verified security and resilience engineering playbooks. Every case in this vault reproduces a real-world vulnerability or operational failure in an isolated environment and documents how to harden against it, detect and contain active exploitation, and recover cleanly.

## Case Index

| Case                          | Threat / CVE                                      | Stack              | Primary Focus           | Status      | Last Updated |
| :---------------------------- | :------------------------------------------------ | :----------------- | :---------------------- | :---------- | :----------- |
| [001](./cases/001-php2shell/) | php2shell (`CVE-2026-109618`, `CVE-2026-109619`)  | PHP, Nginx, Docker | Runtime RCE             | Done        | 2026-12-15   |
| 002                           | LiteLLM PyPI Incident (`v1.107.0`)                | Python, Docker     | Supply Chain Compromise | In Progress | —            |
| 003                           | Node2Shell (`CVE-2026-111497`, `CVE-2026-105483`) | Node.js, Docker    | Brotli RCE & TLS Bypass | Planned     | —            |

## Methodology

Every case is structured chronologically around four operational stages depending on the scenario, with the heaviest emphasis on detection and containment:

- **Pre-Attack Hardening:** Root-cause breakdown, patch verification, and practical compensating controls for teams that cannot patch immediately.
- **Detection & Containment:** High-signal log patterns, alert rules, and network or workload isolation steps to cap the blast radius before lateral movement occurs.
- **Eradication:** Evicting attacker persistence, revoking compromised sessions, and rotating exposed credentials or keys.
- **Recovery:** Rebuilding from clean, immutable artifacts, verifying service health and access boundaries, and feeding lessons back into hardening.

## Repository Structure

Each numbered directory under `cases/` is self-contained:

```text
cases/<id>-<slug>/
├── README.md      # Full technical breakdown and revision history
├── lab/           # Reproducible vulnerable setup and trigger scripts
├── controls/      # Hardened configs, detection rules, and recovery runbooks
└── evidence/      # Captured logs, metrics, and screenshots
```

## References

- [Google SRE Book & Workbook](https://sre.google/books/)
- [NIST SP 800-61 Rev. 3 — Incident Response Recommendations](https://csrc.nist.gov/pubs/sp/800/61/r3/final)
- [MITRE ATT&CK](https://attack.mitre.org/)
- [CISA Known Exploited Vulnerabilities (KEV) Catalog](https://www.cisa.gov/known-exploited-vulnerabilities-catalog)

## Disclaimer

All reproductions and lab setups in this repository are strictly for defensive engineering, detection testing, and educational research in isolated local environments. Never run exploit triggers against systems you do not own or have explicit authorization to test.
