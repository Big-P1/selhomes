# Flowcharts

<!--
AI contribution declaration (supplied estimate; not independently verified): AI 25%, Human 75%.
AI-assisted sections, reasons and implications: Assisted with converting business workflows into structured technical diagrams.
Human contribution (as reported): Established original business processes, customer journeys and system workflow requirements.
-->


## Architecture
```mermaid
flowchart LR
    V[Visitor browser] -->|HTTPS GET/POST| A[Apache + PHP 8.3<br/>document root: public/]
    S[Staff browser] -->|HTTPS + session| A
    A --> B[app/bootstrap.php<br/>config · errors · headers · session]
    B --> C[Controllers<br/>public/*.php, public/admin/*.php]
    C --> F[Business functions<br/>app/*.php]
    F --> D[(MySQL / MariaDB)]
    F --> ST[(storage/ outside web root<br/>listing-images · private-uploads)]
    F -->|HTTPS API| BR[Brevo email]
    F -->|HTTPS API| PS[Paystack]
    PS -->|signed webhook| C
    CR[cron: tools/*.php] --> F
```

## Seller submission
```mermaid
flowchart TD
    A[POST sell.php multipart] --> B{Body too large?}
    B -- yes --> X1[413 + message]
    B -- no --> C{CSRF valid?}
    C -- no --> X2[403]
    C -- yes --> D{Unexpected fields / honeypot?}
    D -- yes --> X3[400]
    D -- no --> E{Rate limit 6/hour/IP}
    E -- over --> X4[429 Retry-After]
    E -- ok --> F[Validate every field + photo batch]
    F -- errors --> X5[422 form with field errors]
    F -- ok --> G[Check + re-encode photos to private storage]
    G -- rejected --> X5
    G -- ok --> H[[BEGIN: insert request, images, notification job; COMMIT]]
    H -- duplicate key --> I[Show the first submission's reference]
    H -- DB error --> J[Delete stored files, 500 with reference]
    H -- committed --> K[Try to send email now]
    K --> L[303 → thanks.php with reference + Paystack fee option]
```

## Buyer inquiry
```mermaid
flowchart TD
    A[POST property.php?id=N] --> B{Listing published?}
    B -- no --> X[404]
    B -- yes --> C[CSRF, fields, honeypot, rate limit]
    C --> D{Valid, ID matches page, not sold?}
    D -- no --> E[422 modal re-opened with errors]
    D -- yes --> F[[BEGIN: lock listing, re-check published, insert inquiry + job; COMMIT]]
    F --> G[Email attempt] --> H[303 thanks.php]
```

## Staff activation and login
```mermaid
flowchart TD
    A[Admin invites: email, name, role + own password] --> B[Staff row status=invited + token hash, email link]
    B --> C[activate.php?token=…] --> D[Token moved to session, redirect to clean URL]
    D --> E{Token valid, unused, < 24h?}
    E -- no --> F[Invalid link message]
    E -- yes --> G[Choose 12+ char password] --> H[[Lock token, mark used, set hash, status=active]] --> I[Redirect to login]
    I --> J[POST login.php + CSRF] --> K{Throttle ok?}
    K -- no --> L[429]
    K -- yes --> M{password_verify, status active}
    M -- no --> N[Generic error, count failure]
    M -- yes --> O[New session ID, rotate CSRF, store session_version] --> P[Portal]
    P --> Q{Every request: idle < 30m, age < 8h, status active, session_version matches, role allows page?}
    Q -- no --> R[Login / 403]
```

## Publishing a listing
```mermaid
flowchart TD
    A[Seller request approved] --> B[Create draft: copy property fields + chosen photos only]
    C[Add Property form] --> D[Draft]
    B --> D
    D --> E[Edit + upload photos; version check on each save]
    E --> F[Private preview]
    F --> G{Publish: title, description, location, type, price, ≥1 photo, land has no beds/baths?}
    G -- no --> H[List of problems]
    G -- yes --> I[published_at set → visible on site, New Listings, sitemap]
    I --> J[Feature / reserved / sold / archive]
```

## Image authorisation (image.php)
```mermaid
flowchart TD
    A[GET image.php?k=KEY&s=SIZE] --> B{KEY is 32 hex, SIZE full/thumb?}
    B -- no --> X[404]
    B -- yes --> C{Listing image?}
    C -- yes --> D{Listing published?}
    D -- yes --> E[Serve, public cache]
    D -- no --> F{Staff with properties permission?}
    F -- yes --> G[Serve, no-store]
    F -- no --> X
    C -- no --> H{Seller image and staff with inquiries permission?}
    H -- yes --> I[Audit + serve, no-store]
    H -- no --> X
```

## Email retry
```mermaid
flowchart TD
    A[cron retry-mail.php every 5 min] --> B[Select due jobs: pending/failed, attempts < 6, next_attempt_at passed]
    B --> C[[Atomic claim: UPDATE … SET status=sending, lease 2 min WHERE still claimable]]
    C -- not claimed --> D[Skip: another worker has it]
    C -- claimed --> E[Send via Brevo]
    E -- ok --> F[status=sent]
    E -- error --> G[status=failed, short error code, next attempt after 2^n minutes]
    G --> H[Overview shows it; staff can press Retry now]
```

## Listing-fee payment (Paystack)
```mermaid
sequenceDiagram
    participant Seller
    participant Site as SELHOMES (PHP)
    participant PS as Paystack
    Seller->>Site: POST pay.php (CSRF, request from session)
    Site->>Site: insert payments row (pending, PAY-ref, amount from config)
    Site->>PS: POST /transaction/initialize (secret key, pesewas, GHS, card + mobile_money)
    PS-->>Site: authorization_url
    Site-->>Seller: 303 to Paystack checkout
    Seller->>PS: pays with MoMo or card
    PS-->>Seller: redirect to payment-callback.php?reference=…
    Seller->>Site: GET callback
    Site->>PS: GET /transaction/verify/ref (secret key)
    PS-->>Site: status, amount, currency, channel
    Site->>Site: amount+currency match? → status=success (once), queue staff email
    PS->>Site: webhook charge.success (HMAC-SHA512 signed)
    Site->>Site: verify signature → verify again (idempotent)
```
