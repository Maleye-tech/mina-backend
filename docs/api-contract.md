# Contrat d'API — Mina Care (étapes 3 à 5 + étape 3 révisée)

> Statut : **document de référence**. Il décrit le contrat cible des espaces
> Étudiant, Ambassadeur et Professionnel. Il ne crée aucune route, migration
> ni modèle. Chaque section indique si le contrat est **déjà implémenté** ou
> **planifié**.
>
> Légende : ✅ implémenté · 🚧 planifié (cible des étapes 3 à 5).

---

## 1. Conventions générales

### 1.1 URL de base

| Usage | URL de base |
| --- | --- |
| Toutes les routes métier (Care, Ambassadeur, Professionnel, Moi, WellBeing, Chat) | `{APP_URL}/api/v1` |
| Configuration des fonctionnalités (exception historique) | `{APP_URL}/api/config/features` |

Décision retenue : les nouvelles routes **Care / Ambassadeur / Professionnel**
sont exposées sous **`/api/v1`** pour rester cohérentes avec les modules
existants (`/api/v1/wellbeing`, `/api/v1/conversations`, `/api/v1/appointments`,
`/api/v1/pro/...`). Les anciens chemins sans version (`/api/appointments`,
`/api/professionals`, `/api/pro/alerts`, `/api/alerts`) restent des **alias
legacy** tant que le frontend n'a pas migré (voir §9).

Les chemins indiqués dans ce document sont donc à préfixer par `{APP_URL}/api/v1`,
sauf mention contraire.

### 1.2 Authentification

- En-tête : `Authorization: Bearer <token Sanctum>`.
- Toutes les routes protégées exigent le jeton avec l'abilité `full-access`.
- Le rôle autorisé est indiqué pour chaque route. Rôles possibles :
  `student`, `ambassador`, `professional`, `partner`, `admin`.
- Un utilisateur n'accède qu'à ses propres ressources. Une ressource d'un autre
  utilisateur renvoie **`404`** (et non `403`) afin de ne pas révéler son
  existence.

### 1.3 Format des réponses

Collection paginée (réponse standard Laravel API Resource) :

```json
{
  "data": [ { "id": 1 } ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 3,
    "path": "https://.../api/v1/care/appointments",
    "per_page": 20,
    "to": 20,
    "total": 45
  }
}
```

Collection non paginée : `{ "data": [ ... ] }`.

Ressource unique retournée directement par une API Resource : `{ "data": { ... } }`.

Réponse d'action (création, mise à jour, suppression) : objet nommé, par exemple
`{ "message": "...", "appointment": { ... } }`.

### 1.4 Codes HTTP

| Code | Signification |
| --- | --- |
| `200` | Lecture ou action réussie. |
| `201` | Ressource créée. |
| `401` | Jeton absent, invalide ou expiré. |
| `403` | Rôle insuffisant, consentement manquant, ressource fermée (ex. chat après séance). |
| `404` | Ressource introuvable ou non accessible à l'utilisateur. |
| `422` | Erreur de validation métier. |
| `429` | Limite de débit atteinte. |
| `500` | Erreur serveur. |

### 1.5 Format d'erreur de validation (`422`)

```json
{
  "message": "Le choix d’un créneau horaire est obligatoire. (and 1 more error)",
  "errors": {
    "availability_slot_id": [
      "Le choix d’un créneau horaire est obligatoire."
    ]
  }
}
```

### 1.6 Pagination et filtres

- `per_page` : entier, `1..50` (certaines listes plafonnent à `100`).
- Les listes de rendez-vous sont triées par `scheduled_at` décroissant, sauf
  contrat contraire.
- Les listes de conversations sont triées par `COALESCE(last_message_at, created_at)` décroissant.

### 1.7 Règles produit transverses

- **Anonymat strict** : un ambassadeur ou un professionnel ne voit **jamais**
  le nom réel, l'e-mail, le téléphone ni l'université d'un étudiant. Il ne voit
  que son **pseudonyme** et un identifiant anonymisé (`anon_...`).
- **Séparation Care / Études** : aucune donnée Care (rendez-vous, alertes,
  conversations, tests) n'apparaît dans les espaces Études (Progress,
  Dashboard étudiant, Subscriptions). Inversement, aucune donnée académique
  n'apparaît dans les espaces Care.
- **Ambassadeur = premier contact** : le libellé côté étudiant est
  « Discuter avec un ambassadeur ». On n'emploie jamais « rendez-vous » pour
  un échange avec un ambassadeur (le terme est réservé aux professionnels).
- **Disclaimer tests mentaux** (valeur exacte, alignée à l'étape 5) :
  « Ce résultat est une orientation, pas un diagnostic ».
- **Fonctionnalités masquées** : `GET /api/config/features` expose
  `library`, `anatomy3d`, `mental_tests`. Quand une fonctionnalité est
  désactivée, ses routes répondent `404` (la Library est déjà protégée par
  `EnsureLibraryEnabled`).

### 1.8 Enums de référence

**Rôles (`UserRole`)** : `student` (Étudiant), `ambassador` (Ambassadeur),
`professional` (Professionnel de santé mentale), `partner`
(Partenaire institutionnel), `admin` (Administrateur).

**Statut de rendez-vous (`AppointmentStatus`)** :

| Valeur | Libellé |
| --- | --- |
| `requested` | Demandé |
| `pending` | En attente |
| `proposed` | Nouveau créneau proposé |
| `confirmed` | Confirmé |
| `declined` | Décliné |
| `cancelled` | Annulé |
| `completed` | Terminé |

**Statut d'alerte (`AlertStatus`)** : `open` (Ouverte (à traiter)),
`handled` (Traitée).

**Spécialité (`ProfessionalSpecialty`)** : `psychologue` (Psychologue clinicien),
`psychiatre` (Médecin psychiatre), `conseiller` (Conseiller d'écoute
psychosociale).

**Mode de consultation (`SlotMode`)** : `visio` (Visioconférence (lien sécurisé)),
`chat` (Chat écrit en direct).

**Type de test (`AssessmentTestType`)** : `anxiety` (Anxiété), `stress` (Stress),
`wellbeing` (Bien-être).

---

## 2. Configuration publique

### 2.1 `GET /api/config/features` ✅

> Exception : **sans** préfixe `/v1`.

- **Rôle** : public (pas d'authentification).
- **Réponse `200`** :

```json
{
  "library": true,
  "anatomy3d": false,
  "mental_tests": true
}
```

- **Erreurs** : `500`.

---

## 3. Espace Étudiant

> Note d'implémentation : les chemins `care/*` ont été ajoutés à l'étape 3
> comme alias canoniques. Les anciens chemins `/api/v1/appointments*`,
> `/api/professionals*` et `/api/alerts` restent disponibles (voir §8).

### 3.1 Ambassadeurs (premier contact)

#### 3.1.1 `GET /care/ambassadors` ✅

Liste des ambassadeurs **vérifiés** (formés), actifs et disponibles pour le chat
(`is_available_for_chat=true`), triés par pseudonyme.

- **Rôle** : `student`.
- **Query** : `per_page` (1..50, défaut 20).
- **Réponse `200`** (collection paginée) :

```json
{
  "data": [
    {
      "id": 42,
      "pseudonym": "Awa_237",
      "role": "ambassador",
      "role_label": "Ambassadeur",
      "is_verified": true,
      "is_available": true,
      "training_date": "2026-10-01",
      "university": "Université de Yaoundé I",
      "is_active": true
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

- **Erreurs** : `401`, `403` (rôle), `422` (`per_page`), `429`.

#### 3.1.2 `POST /care/ambassadors/request` ✅

Oriente automatiquement l'étudiant vers un ambassadeur vérifié, actif et
disponible pour le chat, puis
ouvre (ou retrouve) la conversation. Alias de
`POST /api/v1/chat/request-ambassador` ✅.

- **Rôle** : `student`.
- **Corps** : aucun.
- **Réponse `200`** (`ConversationResource`) :

```json
{
  "message": "Vous êtes maintenant connecté avec un pair aidant / ambassadeur formé.",
  "data": {
    "id": 12,
    "participant": {
      "id": 42,
      "name": "Awa_237",
      "pseudonym": "Awa_237",
      "role": "ambassador",
      "role_label": "Ambassadeur"
    },
    "last_message": null,
    "last_message_at": null,
    "is_with_ambassador": true,
    "crisis_flagged_at": null,
    "status": "active",
    "escalation": {
      "from_conversation_id": null,
      "to_conversation_id": null,
      "professional_id": null,
      "professional_name": null,
      "proposed_at": null,
      "escalated_at": null,
      "requires_student_consent": false
    },
    "unread_count": 0,
    "created_at": "2026-12-03T10:00:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403`, `404`
  (`Aucun ambassadeur disponible pour le moment...`), `429`.

### 3.2 Professionnels de santé

#### 3.2.1 `GET /care/professionals` ✅

Liste des profils professionnels vérifiés et actifs.

- **Rôle** : `student`, `ambassador`, `professional`, `admin`
  (route actuellement protégée par `auth:sanctum`).
- **Query** : `specialty` (enum), `per_page` (1..50, défaut 20).
- **Réponse `200`** (`ProfessionalProfileResource`, collection paginée) :

```json
{
  "data": [
    {
      "id": 7,
      "profile_id": 3,
      "user_id": 7,
      "display_name": "Dr. Nkoulou",
      "specialty": "psychologue",
      "specialty_label": "Psychologue clinicien",
      "languages": ["Français"],
      "bio": "Spécialisé dans l'accompagnement des étudiants.",
      "photo_path": null,
      "is_verified": true,
      "has_accepted_charter": true,
      "charter_accepted_at": "2026-11-20T09:00:00+00:00",
      "created_at": "2026-11-01T09:00:00+00:00"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

> ⚠️ `id` **et** `user_id` valent l'identifiant utilisateur du professionnel.
> C'est cet `id` qu'il faut utiliser pour `/care/professionals/{id}/slots`.

- **Erreurs** : `401`, `422` (`per_page`, `specialty`), `429`.

#### 3.2.2 `GET /care/professionals/{id}/slots` ✅

Créneaux disponibles d'un professionnel vérifié.

- **Rôle** : authentifié.
- **Paramètre** : `id` = identifiant utilisateur du professionnel.
- **Réponse `200`** (`AvailabilitySlotResource`, collection non paginée) :

```json
{
  "data": [
    {
      "id": 101,
      "professional_id": 7,
      "starts_at": "2026-12-10T14:00:00+00:00",
      "ends_at": "2026-12-10T14:45:00+00:00",
      "mode": "visio",
      "mode_label": "Visioconférence (lien sécurisé)",
      "is_booked": false,
      "created_at": "2026-12-01T08:00:00+00:00"
    }
  ]
}
```

- **Erreurs** : `401`, `404` (professionnel introuvable/non vérifié), `429`.

### 3.3 Rendez-vous Care

> **Flux canonique** : `professional_profiles` + `availability_slots` +
> `StudentCareController` (routes `/care/*` ci-dessous). Le flux legacy
> (`appointment_slots`, `appointment_availabilities`,
> `appointment_professionals`, `AppointmentsController` et routes
> `/appointments*`) est **gelé/déprécié** : conservé pour compatibilité,
> aucune évolution fonctionnelle, aucune donnée supprimée.

#### 3.3.1 `POST /care/appointments` ✅

Réserve un créneau auprès d'un professionnel.

- **Rôle** : `student`.
- **Corps** :

```json
{
  "availability_slot_id": 101,
  "reason": "Anxiété avant les examens"
}
```

- **Réponse `201`** :

```json
{
  "message": "Votre demande de rendez-vous a été envoyée au professionnel.",
  "appointment": {
    "id": 500,
    "status": "requested",
    "status_label": "Demandé",
    "scheduled_at": "2026-12-10T14:00:00+00:00",
    "duration_minutes": 45,
    "consultation_type": "visio",
    "reason": "Anxiété avant les examens",
    "meeting_url": null,
    "responded_at": null,
    "student": { "id": "anon_1a2b3c4d5e6f7a8b", "pseudonym": "Awa" },
    "professional": {
      "id": 7,
      "display_name": "Dr. Nkoulou",
      "specialty": "psychologue",
      "specialty_label": "Psychologue clinicien",
      "photo_path": null
    },
    "slot": {
      "id": 101,
      "professional_id": 7,
      "starts_at": "2026-12-10T14:00:00+00:00",
      "ends_at": "2026-12-10T14:45:00+00:00",
      "mode": "visio",
      "mode_label": "Visioconférence (lien sécurisé)",
      "is_booked": true,
      "created_at": "2026-12-01T08:00:00+00:00"
    },
    "has_private_note": false,
    "can_chat": false,
    "can_send_messages": false,
    "created_at": "2026-12-03T10:05:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403` (rôle), `404` (créneau/professionnel),
  `422` (`availability_slot_id` requis/inexistant, `reason` > 255,
  « Ce créneau horaire n’est plus disponible. »), `429`.

#### 3.3.2 `GET /care/appointments` ✅

Historique des rendez-vous de l'étudiant.

- **Rôle** : authentifié (le contrôleur filtre par `student_id`).
- **Query** : `per_page` (1..50, défaut 20).
- **Réponse `200`** : collection paginée de `CareAppointmentResource` (§3.3.1).
- **Erreurs** : `401`, `422`, `429`.

#### 3.3.3 `GET /care/appointments/{id}` ✅

Détail d'un rendez-vous.

- **Rôle** : étudiant propriétaire.
- **Réponse `200`** : `{ "data": CareAppointmentResource }`.
- **Erreurs** : `401`, `403`, `404`, `429`.

#### 3.3.4 `POST /care/appointments/{id}/cancel` ✅

Annule un rendez-vous étudiant.

- **Rôle** : étudiant propriétaire.
- **Corps** : `{ "reason": "Empêchement personnel" }` (`reason` nullable, max 500).
- **Réponse `200`** :

```json
{
  "message": "Votre rendez-vous a été annulé avec succès.",
  "appointment": { "...": "CareAppointmentResource avec status=cancelled" }
}
```

- **Erreurs** : `401`, `403`, `404`, `422`
  (« Ce rendez-vous ne peut plus être annulé. »), `429`.

#### 3.3.5 `POST /care/appointments/{id}/accept-proposal` ✅

Accepte le nouveau créneau proposé par le professionnel.

- **Rôle** : étudiant propriétaire.
- **Corps** : aucun.
- **Réponse `200`** :

```json
{
  "message": "Le nouveau créneau proposé a été accepté.",
  "appointment": { "...": "CareAppointmentResource avec status=confirmed" }
}
```

- **Erreurs** : `401`, `403`, `404`, `422`
  (« Aucune proposition de créneau n’est en attente pour ce rendez-vous. »), `429`.

#### 3.3.6 `GET /care/appointments/{id}/messages` ✅

Messages du rendez-vous. Marque les messages reçus comme lus.

- **Rôle** : étudiant propriétaire (le chat est accessible après confirmation).
- **Réponse `200`** (`CareMessageResource`, collection non paginée) :

```json
{
  "data": [
    {
      "id": 900,
      "conversation_id": 12,
      "is_me": true,
      "body": "Bonjour docteur, merci pour le créneau.",
      "read_at": null,
      "created_at": "2026-12-10T14:02:00+00:00"
    }
  ]
}
```

- **Erreurs** : `401`, `403`, `404`, `429`.

#### 3.3.7 `POST /care/appointments/{id}/messages` ✅

Envoie un message dans le chat du rendez-vous.

- **Rôle** : étudiant propriétaire.
- **Corps** : `{ "body": "Bonjour docteur, ..." }` (requis, 1..5000).
- **Réponse `201`** :

```json
{
  "message": "Message envoyé.",
  "data": {
    "id": 901,
    "conversation_id": 12,
    "is_me": true,
    "body": "Bonjour docteur, ...",
    "read_at": null,
    "created_at": "2026-12-10T14:03:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403`
  (« Le tchat est fermé après la fin de la séance. ... »), `404`,
  `422` (`body`), `429` (30/min).

#### 3.3.8 `POST /care/alerts` ✅

Crée une alerte d'urgence destinée à l'équipe d'écoute.

- **Rôle** : `student`.
- **Corps** :

```json
{
  "appointment_id": 500,
  "message": "Je ne me sens pas en sécurité ce soir."
}
```

  - `appointment_id` : nullable, entier, doit appartenir à l'étudiant.
  - `message` : nullable, max 1000.
- **Réponse `201`** :

```json
{
  "message": "Votre alerte a été transmise à notre équipe d’écoute d’urgence.",
  "alert": {
    "id": 55,
    "appointment_id": 500,
    "message": "Je ne me sens pas en sécurité ce soir.",
    "status": "open",
    "status_label": "Ouverte (à traiter)",
    "student": { "id": "anon_1a2b3c4d5e6f7a8b", "pseudonym": "Awa" },
    "handled_by": null,
    "handled_at": null,
    "created_at": "2026-12-03T22:00:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403` (rôle), `422`
  (« Ce rendez-vous ne vous appartient pas. », `message` > 1000),
  `429` (5/min).

### 3.4 Conversations générales (Chat)

> Module Chat, déjà implémenté sous `/api/v1/conversations`. Voir §3.4.6 pour
> l'anonymat côté ambassadeur/professionnel.

#### 3.4.1 `GET /conversations` ✅

- **Rôle** : `student`, `ambassador`, `professional`.
- **Query** : `per_page` (1..100, défaut 15).
- **Réponse `200`** : collection paginée de `ConversationResource` :

```json
{
  "data": [
    {
      "id": 12,
      "participant": {
        "id": 7,
        "name": "Anonyme",
        "pseudonym": "Anonyme",
        "role": "professional",
        "role_label": "Professionnel de santé mentale"
      },
      "last_message": {
        "id": 901,
        "conversation_id": 12,
        "sender_pseudonym": "Awa",
        "is_mine": false,
        "body": "À bientôt.",
        "is_crisis": false,
        "crisis_keywords": [],
        "read_at": null,
        "created_at": "2026-12-10T14:10:00+00:00"
      },
      "last_message_at": "2026-12-10T14:10:00+00:00",
      "is_with_ambassador": false,
      "crisis_flagged_at": null,
      "status": "active",
      "escalation": {
        "from_conversation_id": null,
        "to_conversation_id": null,
        "professional_id": null,
        "professional_name": null,
        "proposed_at": null,
        "escalated_at": null,
        "requires_student_consent": false
      },
      "unread_count": 1,
      "created_at": "2026-12-10T13:00:00+00:00"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
}
```

- **Erreurs** : `401`, `403`, `422`, `429`.

#### 3.4.2 `POST /conversations` ✅

Ouvre ou retrouve une conversation directe.

- **Rôle** : `student`, `ambassador`, `professional`.
- **Corps** : `{ "participant_id": 7 }` (requis, entier, ≠ soi-même).
- **Contrainte métier** : côté étudiant ↔ professionnel uniquement. Côté
  professionnel, la conversation doit déjà exister et être liée à un
  rendez-vous confirmé/terminé.
- **Réponse `200`** (existante) ou **`201`** (créée) :

```json
{
  "message": "Conversation ouverte.",
  "data": { "...": "ConversationResource" }
}
```

- **Erreurs** : `401`, `403`, `404` (côté pro, conversation introuvable),
  `422` (`participant_id` requis, auto-conversation, paire non autorisée), `429`.

#### 3.4.3 `GET /conversations/{conversation}` ✅

- **Rôle** : participant à la conversation.
- **Réponse `200`** : `{ "data": ConversationResource }`.
- **Erreurs** : `401`, `403`, `404`.

#### 3.4.4 `GET /conversations/{conversation}/messages` ✅

- **Rôle** : participant. Marque les messages reçus comme lus.
- **Query** : `per_page` (1..100, défaut 20).
- **Réponse `200`** : collection paginée de `MessageResource` (voir §3.4.1 pour
  la forme d'un message).
- **Erreurs** : `401`, `403`, `404`, `422`.

#### 3.4.5 `POST /conversations/{conversation}/messages` ✅

- **Rôle** : participant autorisé à envoyer.
- **Corps** : `{ "body": "..." }` (requis, max 5000).
- **Réponse `201`** :

```json
{
  "message": "Message envoyé.",
  "data": { "...": "MessageResource" },
  "crisis_alert": {
    "message": "Si vous traversez un moment difficile, ...",
    "contacts": [ { "...": "contacts d'urgence" } ]
  }
}
```

  `crisis_alert` n'est présent que si le message déclenche la détection de crise.
- **Erreurs** : `401`, `403`, `404`, `422`, `429` (`throttle:chat-messages`).

#### 3.4.6 `DELETE /conversations/{conversation}/messages/{message}` ✅

- **Rôle** : auteur du message ou `admin`.
- **Réponse `200`** : `{ "message": "Message supprimé." }`.
- **Erreurs** : `401`, `403`, `404`.

#### 3.4.7 `POST /conversations/{conversation}/messages/{message}/report` ✅

- **Rôle** : participant.
- **Corps** : `{ "reason": "..." }` (requis, max 500).
- **Réponse `201`** :

```json
{
  "message": "Signalement enregistré. Notre équipe de modération va examiner ce message.",
  "report_id": 3
}
```

- **Erreurs** : `401`, `403`, `404`, `422`.

#### 3.4.8 `POST /conversations/{conversation}/escalation` ✅

Un ambassadeur propose un **relais professionnel** à l'étudiant. La proposition
n'ouvre **aucun accès** du professionnel à la conversation ou aux messages :
l'étudiant doit d'abord accepter. Une notification est envoyée au professionnel
ciblé.

- **Rôle** : `ambassador`, participant à une conversation
  `is_with_ambassador=true`.
- **Corps** : `{ "professional_id": 7 }` (professionnel actif et vérifié).
- **Réponse `200`** : `{ "message": "...", "data": ConversationResource }` avec
  `status="escalation_proposed"`, `escalation.professional_id` et
  `escalation.requires_student_consent=true`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

#### 3.4.9 `POST /conversations/{conversation}/escalation/accept` ✅

L'étudiant accepte le relais. La conversation ambassadeur passe en statut
`escaladee` et une **nouvelle conversation** étudiant ↔ professionnel est créée
avec `escalated_from_conversation_id` pointant vers l'originale. Le
professionnel est notifié. Un journal d'audit est écrit
(`mental_health_audit_logs`, action `escalation_consent`), sans contenu de
message.

- **Rôle** : `student`, destinataire de la proposition.
- **Corps** : aucun.
- **Réponse `201`** :

```json
{
  "message": "Vous avez accepté le relais professionnel. Une nouvelle discussion sécurisée avec le professionnel est ouverte.",
  "data": {
    "original": { "...": "ConversationResource status=escaladee" },
    "conversation": { "...": "ConversationResource status=active" }
  }
}
```

- **Erreurs** : `401`, `403`, `404`, `429`.

### 3.5 Bien-être et tests mentaux (WellBeing)

> Toutes les routes ci-dessous exigent, en plus du jeton, le consentement
> `mental_health_data`. Un consentement manquant entraîne `403`.

#### 3.5.1 `GET /wellbeing/tests` ✅

- **Rôle** : `student`, `ambassador`, `professional`, `admin`.
- **Query** : `type` (`anxiety|stress|wellbeing`), `per_page` (1..100, défaut 15).
- **Réponse `200`** : collection paginée de `AssessmentTestResource`.

```json
{
  "data": [
    {
      "id": 1,
      "title": "Échelle d'anxiété",
      "description": "Auto-évaluation rapide.",
      "type": "anxiety",
      "type_label": "Anxiété",
      "questions_count": 6,
      "questions": [],
      "disclaimer": "Ce résultat est une orientation, pas un diagnostic",
      "created_at": "2026-11-01T09:00:00+00:00"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
}
```

> ✅ `disclaimer` : « Ce résultat est une orientation, pas un diagnostic ».

- **Erreurs** : `401`, `403` (rôle ou consentement), `422`, `429`.

#### 3.5.2 `GET /wellbeing/tests/{test}` ✅

- **Rôle** : idem.
- **Réponse `200`** :

```json
{
  "test": {
    "id": 1,
    "title": "Échelle d'anxiété",
    "description": "Auto-évaluation rapide.",
    "type": "anxiety",
    "type_label": "Anxiété",
    "questions": [
      {
        "id": 10,
        "question_text": "Je me sens tendu ou crispé.",
        "options": [
          { "key": "0", "label": "Jamais" },
          { "key": "1", "label": "Parfois" },
          { "key": "2", "label": "Souvent" },
          { "key": "3", "label": "Presque toujours" }
        ]
      }
    ],
    "disclaimer": "Ce résultat est une orientation, pas un diagnostic",
    "created_at": "2026-11-01T09:00:00+00:00"
  }
}
```

> Les points par option ne sont **jamais** exposés : le scoring reste serveur.

- **Erreurs** : `401`, `403`, `404`, `429`.

#### 3.5.3 `POST /wellbeing/tests/{test}/results` ✅

- **Rôle** : idem.
- **Corps** :

```json
{
  "answers": [
    { "question_id": 10, "option_key": "2" },
    { "question_id": 11, "option_key": "1" }
  ]
}
```

  - `answers` requis, min 1, pas de `question_id` en double.
- **Réponse `201`** :

```json
{
  "message": "Vos réponses ont bien été enregistrées.",
  "result": {
    "id": 77,
    "score": 8,
    "max_score": 18,
    "percentage": 44,
    "level": "modéré",
    "feedback": null,
    "disclaimer": "Ce résultat est une orientation, pas un diagnostic",
    "answers": [
      { "question_id": 10, "option_key": "2" },
      { "question_id": 11, "option_key": "1" }
    ],
    "test": {
      "id": 1,
      "title": "Échelle d'anxiété",
      "type": "anxiety",
      "type_label": "Anxiété"
    },
    "created_at": "2026-12-03T10:20:00+00:00"
  },
  "disclaimer": "Ce résultat est une orientation, pas un diagnostic"
}
```

- **Erreurs** : `401`, `403`, `404`, `422`, `429`
  (`throttle:wellbeing-test-submissions`).

#### 3.5.4 `GET /wellbeing/results` ✅

- **Rôle** : propriétaire des résultats (ou `admin` selon la policy).
- **Query** : `test_id`, `per_page` (1..100, défaut 15).
- **Réponse `200`** : collection paginée de `UserTestResultResource`.
- **Erreurs** : `401`, `403`, `422`.

#### 3.5.5 `GET /wellbeing/results/{result}` ✅

- **Rôle** : propriétaire ou `admin`.
- **Réponse `200`** : `{ "data": UserTestResultResource }`.
- **Erreurs** : `401`, `403`, `404`.

#### 3.5.6 `GET /wellbeing/emergency-contacts` ✅

- **Rôle** : idem WellBeing.
- **Réponse `200`** (`EmergencyContactResource`, collection non paginée) :

```json
{
  "data": [
    {
      "id": 1,
      "name": "Ligne d'écoute",
      "role_or_description": "Soutien psychologique 24/7",
      "phone_number": "+237 ...",
      "address": null,
      "availability": "24h/24",
      "is_active": true
    }
  ]
}
```

- **Erreurs** : `401`, `403`.

### 3.6 Espace « Moi »

#### 3.6.1 `GET /me/space` ✅

Profil complet de l'utilisateur courant (étudiant, ambassadeur, professionnel).
Alias canonique de `GET /api/auth/me` ✅ : même contrôleur, même payload, même
enveloppe `user`.

- **Rôle** : authentifié.
- **Réponse `200`** :

```json
{
  "user": {
    "id": 5,
    "name": "Awa Diallo",
    "email": "awa@example.com",
    "email_verified": true,
    "role": "student",
    "role_label": "Étudiant",
    "pseudonym": "Awa_237",
    "preferences": {
      "language": "fr",
      "notifications_enabled": true
    },
    "consents": {
      "personal_data": { "granted": true, "version": "1.0", "recorded_at": "2026-11-01T09:00:00+00:00" },
      "mental_health_data": { "granted": true, "version": "1.0", "recorded_at": "2026-11-01T09:00:00+00:00" }
    },
    "role_profile": {
      "type": "student",
      "education_level": "Licence 3",
      "study_field": "Psychologie",
      "university_id": 2,
      "faculty": "FAS",
      "faculty_id": 4,
      "university": "Université de Yaoundé I",
      "onboarding_completed": true
    },
    "student_profile": {
      "education_level": "Licence 3",
      "study_field": "Psychologie",
      "university_id": 2,
      "faculty": "FAS",
      "faculty_id": 4,
      "university": "Université de Yaoundé I",
      "onboarding_completed": true
    }
  }
}
```

> ⚠️ Ce endpoint est le **seul** autorisé à exposer nom, e-mail et université.
> Il n'est jamais consommé par un ambassadeur ou un professionnel pour un
> étudiant. Aucune donnée Care (rendez-vous, alertes, conversations, tests)
> n'est incluse dans cette réponse.

- **Erreurs** : `401`.

---

## 4. Espace Ambassadeur

> L'ambassadeur est le **premier contact** de l'étudiant. Il n'a **jamais**
> accès aux informations identifiantes de l'étudiant (nom, e-mail, téléphone,
> université). Il ne voit que le pseudonyme et l'identifiant anonymisé.

### 4.1 `GET /conversations` / `GET /conversations/{id}` ✅

Identique au §3.4, avec la garantie d'anonymat suivante.

- **Rôle** : `ambassador`.
- **Contrat `participant` pour un ambassadeur** :

```json
{
  "participant": {
    "id": "anon_1a2b3c4d5e6f7a8b",
    "name": "Awa",
    "pseudonym": "Awa",
    "role": "student",
    "role_label": "Étudiant"
  }
}
```

  - `name` **doit** valoir le pseudonyme (compatibilité de champ).
  - Aucun champ `email`, `phone`, `university` n'est exposé.

> ✅ Implémenté à l'étape 3 : `ConversationResource` anonymise désormais les
> étudiants pour les rôles `professional` **et** `ambassador`
> (`AnonymousStudentResource`).

- **Erreurs** : `401`, `403`, `404`, `429`.

### 4.2 `GET|POST /conversations/{conversation}/messages` ✅

- **Rôle** : `ambassador` participant.
- **Corps / réponses** : identiques au §3.4.4 et §3.4.5.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

### 4.3 `POST /care/ambassadors/request` (côté étudiant) ✅

Cf. §3.1.2. L'ambassadeur reçoit la conversation ainsi créée.

### 4.4 `POST /conversations/{conversation}/escalation` ✅

L'ambassadeur propose un relais professionnel (cf. §3.4.8). Il choisit un
professionnel actif et vérifié, mais **ne transmet aucun contenu** et n'ouvre
aucun accès avant le consentement de l'étudiant.

- **Rôle** : `ambassador` participant à une conversation
  `is_with_ambassador=true`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

### 4.5 Disponibilité

L'ambassadeur ne reçoit de nouvelles orientations que si
`users.is_available_for_chat=true` (défaut). La disponibilité est exposée dans
`/care/ambassadors` et `GET /me/space`.

---

## 5. Espace Professionnel

> Toutes les routes `pro/*` exigent `role:professional`. Les routes marquées
> « vérifié » exigent en plus que le profil soit vérifié
> (`professional.verified`), sinon `403`.

### 5.1 Profil

#### 5.1.1 `GET /pro/profile` ✅

- **Rôle** : `professional`.
- **Réponse `200`** :

```json
{
  "profile": {
    "id": 7,
    "profile_id": 3,
    "user_id": 7,
    "display_name": "Dr. Nkoulou",
    "specialty": "psychologue",
    "specialty_label": "Psychologue clinicien",
    "languages": ["Français"],
    "bio": null,
    "photo_path": null,
    "is_verified": false,
    "has_accepted_charter": false,
    "charter_accepted_at": null,
    "created_at": "2026-12-03T09:00:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403`, `429`.

#### 5.1.2 `PUT /pro/profile` ✅

- **Rôle** : `professional`.
- **Corps** :

```json
{
  "display_name": "Dr. Nkoulou",
  "specialty": "psychologue",
  "languages": ["Français", "Anglais"],
  "bio": "Accompagnement des étudiants.",
  "photo_path": null
}
```

- **Réponse `200`** : `{ "message": "...", "profile": ProfessionalProfileResource }`.
- **Erreurs** : `401`, `403`, `422` (`display_name`, `specialty`, `languages`),
  `429`.

#### 5.1.3 `POST /pro/profile/accept-charter` ✅

- **Rôle** : `professional`.
- **Corps** : `{ "accept": true }` (requis, boolean `accepted`).
- **Réponse `200`** :

```json
{
  "message": "La charte de confidentialité et de déontologie a été acceptée avec succès.",
  "profile": { "...": "ProfessionalProfileResource avec has_accepted_charter=true" }
}
```

- **Erreurs** : `401`, `403`, `422`
  (« Vous devez accepter la charte de confidentialité. »), `429`.

### 5.2 Disponibilités (profil vérifié requis)

#### 5.2.1 `GET /pro/availability` ✅

- **Rôle** : `professional` vérifié.
- **Réponse `200`** : `{ "data": [ AvailabilitySlotResource, ... ] }`.
- **Erreurs** : `401`, `403`, `429`.

#### 5.2.2 `POST /pro/availability` ✅

- **Rôle** : `professional` vérifié.
- **Corps** :

```json
{
  "starts_at": "2026-12-10T14:00:00+00:00",
  "ends_at": "2026-12-10T14:45:00+00:00",
  "mode": "visio"
}
```

  - `starts_at` futur, `ends_at` après `starts_at`, `mode` ∈ `visio|chat`.
  - Aucun chevauchement avec une disponibilité existante.
- **Réponse `201`** : `{ "message": "...", "slot": AvailabilitySlotResource }`.
- **Erreurs** : `401`, `403`, `422` (dates, chevauchement), `429`.

#### 5.2.3 `PUT /pro/availability/{id}` ✅

- **Rôle** : `professional` vérifié, propriétaire du créneau.
- **Corps** : mêmes champs, tous optionnels (mise à jour partielle).
- **Réponse `200`** : `{ "message": "Créneau mis à jour.", "slot": { ... } }`.
- **Erreurs** : `401`, `403`, `404`, `422`
  (créneau déjà réservé, chevauchement, dates), `429`.

#### 5.2.4 `DELETE /pro/availability/{id}` ✅

- **Rôle** : `professional` vérifié, propriétaire.
- **Réponse `200`** : `{ "message": "Créneau supprimé avec succès." }`.
- **Erreurs** : `401`, `403`, `404`, `422` (créneau réservé), `429`.

### 5.3 Rendez-vous professionnel (profil vérifié requis)

> Les conversations issues d'une escalade ambassadeur → professionnel
> (`chat_conversations.escalated_from_conversation_id` non nul) sont
> accessibles au professionnel **uniquement après consentement de l'étudiant**,
> sans `appointment`. Elles restent anonymisées côté étudiant.

#### 5.3.1 `GET /pro/appointments` ✅

- **Rôle** : `professional` vérifié.
- **Query** : `status` (enum), `per_page` (1..50, défaut 20).
- **Réponse `200`** : collection paginée de `CareAppointmentResource`.
- **Erreurs** : `401`, `403`, `422`, `429`.

#### 5.3.2 `GET /pro/appointments/{id}` ✅

- **Rôle** : `professional` propriétaire.
- **Réponse `200`** : `{ "data": CareAppointmentResource }`.
- **Erreurs** : `401`, `403`, `404`, `429`.

#### 5.3.3 `POST /pro/appointments/{id}/confirm` ✅

Confirme une demande (`requested|pending`) et ouvre la messagerie.

- **Rôle** : `professional` propriétaire.
- **Corps** : aucun.
- **Réponse `200`** :

```json
{
  "message": "Rendez-vous confirmé. La messagerie avec l’étudiant est ouverte.",
  "appointment": { "...": "CareAppointmentResource status=confirmed" }
}
```

- **Erreurs** : `401`, `403`, `404`, `422`
  (« Seule une demande en attente peut être confirmée. »), `429`.

#### 5.3.4 `POST /pro/appointments/{id}/decline` ✅

Décline une demande (`requested|pending|proposed`) et libère le créneau.

- **Rôle** : `professional` propriétaire.
- **Corps** : aucun.
- **Réponse `200`** : `{ "message": "...", "appointment": { "...": "status=declined" } }`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

#### 5.3.5 `POST /pro/appointments/{id}/propose` ✅

Propose un autre créneau.

- **Rôle** : `professional` propriétaire.
- **Corps** : `{ "availability_slot_id": 102 }` (requis, entier, existe).
- **Réponse `200`** :

```json
{
  "message": "Le nouveau créneau a été proposé à l’étudiant.",
  "appointment": { "...": "CareAppointmentResource status=proposed" }
}
```

- **Erreurs** : `401`, `403`, `404`, `422`
  (« Ce créneau horaire n’est plus disponible. »), `429`.

#### 5.3.6 `POST /pro/appointments/{id}/complete` ✅

Marque une séance confirmée comme terminée.

- **Rôle** : `professional` propriétaire.
- **Corps** : aucun.
- **Réponse `200`** : `{ "message": "...", "appointment": { "...": "status=completed" } }`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

#### 5.3.7 `PUT /pro/appointments/{id}` ✅

Met à jour le lien de visioconférence.

- **Rôle** : `professional` propriétaire.
- **Corps** : `{ "meeting_url": "https://..." }` (requis, URL HTTPS, max 500).
- **Réponse `200`** : `{ "message": "...", "appointment": { "...": "meeting_url" } }`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

#### 5.3.8 `GET /pro/appointments/{id}/messages` ✅

- **Rôle** : `professional` propriétaire. Marque les messages reçus comme lus.
- **Réponse `200`** : `{ "data": [ CareMessageResource, ... ] }`.
- **Erreurs** : `401`, `403`, `404`, `429`.

#### 5.3.9 `POST /pro/appointments/{id}/messages` ✅

- **Rôle** : `professional` propriétaire.
- **Corps** : `{ "body": "..." }` (requis, 1..5000).
- **Réponse `201`** : `{ "message": "Message envoyé.", "data": CareMessageResource }`.
- **Erreurs** : `401`, `403` (chat fermé), `404`, `422`, `429` (30/min).

#### 5.3.10 `GET /pro/appointments/{id}/note` ✅

Note confidentielle de séance (accessible après confirmation).

- **Rôle** : `professional` propriétaire.
- **Réponse `200`** : `{ "note": SessionNoteResource | null }`.

```json
{
  "note": {
    "id": 4,
    "appointment_id": 500,
    "body": "Note clinique confidentielle.",
    "created_at": "2026-12-10T15:00:00+00:00",
    "updated_at": "2026-12-10T15:00:00+00:00"
  }
}
```

- **Erreurs** : `401`, `403`, `404`, `429`.

#### 5.3.11 `PUT /pro/appointments/{id}/note` ✅

- **Rôle** : `professional` propriétaire.
- **Corps** : `{ "body": "Note clinique confidentielle." }` (requis, 1..20000).
- **Réponse `200`** : `{ "message": "...", "note": SessionNoteResource }`.
- **Erreurs** : `401`, `403`, `404`, `422`, `429`.

### 5.4 Alertes (profil vérifié requis)

> Une crise détectée dans un message étudiant crée automatiquement une
> `urgent_alert` `open` et notifie les professionnels vérifiés, sans attendre
> de consentement. Le message de l'alerte est générique (aucun contenu).

#### 5.4.1 `GET /pro/alerts` ✅

- **Rôle** : `professional` vérifié.
- **Query** : `status` (`open|handled`), `per_page` (1..50, défaut 20).
- **Réponse `200`** : collection paginée de `UrgentAlertResource` (voir §3.3.8).
- **Erreurs** : `401`, `403`, `422`, `429`.

#### 5.4.2 `POST /pro/alerts/{id}/handle` ✅

- **Rôle** : `professional` vérifié.
- **Corps** : aucun.
- **Réponse `200`** :

```json
{
  "message": "L’alerte a été marquée comme prise en charge avec succès.",
  "alert": { "...": "UrgentAlertResource status=handled" }
}
```

- **Erreurs** : `401`, `403`, `404`, `429`.

---

## 6. Règles de sécurité et de confidentialité

### 6.1 Anonymat

- Les ressources `AnonymousStudentResource` exposent seulement
  `{ "id": "anon_<16 hex>", "pseudonym": "..." }`.
- `CareAppointmentResource.student`, `UrgentAlertResource.student` et les
  conversations vues par un professionnel **ou un ambassadeur** utilisent cette
  ressource (corrigé à l'étape 3).

### 6.2 Détection de crise

- Un message envoyé via le Chat peut être marqué `is_crisis=true` avec
  `crisis_keywords` (serveur). La conversation porte alors
  `crisis_flagged_at`.
- Si l'expéditeur est un étudiant, une `urgent_alerts` (`status=open`) est
  créée immédiatement, **sans attendre de consentement**. Son message est
  générique : aucun contenu de conversation n'y est recopié.
- Les professionnels vérifiés actifs reçoivent une notification d'alerte.
- La réponse d'envoi peut inclure un bloc `crisis_alert` avec des contacts
  d'urgence.
- Les contacts proviennent de `config/care.php`
  (`CARE_EMERGENCY_CONTACTS`) et de `GET /wellbeing/emergency-contacts`.

### 6.2.1 Journal d'audit santé mentale

- Chaque accès non-propriétaire d'un ambassadeur, professionnel ou administrateur
  à une conversation, une note de séance ou un résultat de test étudiant écrit
  une ligne dans `mental_health_audit_logs` : `accessor_id`, `student_id`,
  `resource_type`, `resource_id`, `action`, `ip_address`, `user_agent`,
  `accessed_at`.
- Aucun corps de message, contenu de note ou résultat détaillé n'est journalisé.
- L'accès en lecture aux messages d'une conversation
  (`GET /conversations/{conversation}/messages`) est journalisé côté
  ambassadeur/professionnel sous `resource_type=chat_conversation`.

### 6.3 Consentements

- Consentements gérés par `config/privacy.php` : `personal_data` et
  `mental_health_data` (versions configurables).
- Les routes WellBeing exigent `consent:mental_health_data`.
- Les données de santé mentale ne doivent jamais fuiter hors de l'espace Care.

### 6.4 Limites de débit

| Route | Limite |
| --- | --- |
| `POST /care/appointments` | `throttle:60,1` (groupe) |
| `POST /care/appointments/{id}/messages` | `throttle:30,1` |
| `POST /pro/appointments/{id}/messages` | `throttle:30,1` |
| `POST /care/alerts` | `throttle:5,1` |
| `POST /conversations/{c}/messages` | `throttle:chat-messages` |
| `POST /wellbeing/tests/{test}/results` | `throttle:wellbeing-test-submissions` |
| Groupe Auth (login, reset, etc.) | `5..10/min` selon la route |

### 6.5 Fonctionnalités masquées

- `GET /api/config/features` renvoie l'état de `library`, `anatomy3d`,
  `mental_tests`.
- Library : middleware `EnsureLibraryEnabled` → `404` si désactivée.
- Tests mentaux : à masquer côté client si `mental_tests=false`.
- Anatomie 3D : API provisoire, fournisseur et variables d'environnement non
  encore figés (contrat à compléter à l'étape concernée).

---

## 7. Matrice des rôles par espace

| Espace | Routes | Rôles |
| --- | --- | --- |
| Public | `GET /api/config/features` | — |
| Étudiant — Care | `/care/ambassadors*`, `/care/professionals*`, `/care/appointments*`, `/care/alerts` | `student` pour les actions ; lecture professionnels ouverte aux authentifiés |
| Étudiant — Chat | `/conversations*` | `student`, `ambassador`, `professional` |
| Étudiant — Escalade | `/conversations/{id}/escalation/accept` | `student` destinataire |
| Ambassadeur — Escalade | `/conversations/{id}/escalation` | `ambassador` participant |
| Étudiant — WellBeing | `/wellbeing/*` | `student`, `ambassador`, `professional`, `admin` + consentement |
| Ambassadeur | `/conversations*` | `ambassador` (étudiant anonymisé) |
| Professionnel | `/pro/profile*` | `professional` |
| Professionnel (vérifié) | `/pro/availability*`, `/pro/appointments*`, `/pro/alerts*` | `professional` vérifié |
| Moi | `/me/space` | authentifié |

---

## 8. Alias legacy et migration

| Cible `/api/v1` | Alias legacy actuel | Statut |
| --- | --- | --- |
| `/api/v1/care/professionals` | `/api/professionals` | ✅ ajouté (étape 3) |
| `/api/v1/care/professionals/{id}/slots` | `/api/professionals/{id}/slots` | ✅ ajouté (étape 3) |
| `/api/v1/care/appointments*` | `/api/appointments*` | ✅ ajouté (étape 3) |
| `/api/v1/care/alerts` | `/api/alerts` | ✅ ajouté (étape 3) |
| `/api/v1/care/ambassadors` | — (nouveau) | ✅ ajouté (étape 3) |
| `/api/v1/care/ambassadors/request` | `/api/v1/chat/request-ambassador` | ✅ ajouté (étape 3) |
| `/api/v1/me/space` | `/api/auth/me` | ✅ ajouté (étape 4) |
| `/api/v1/pro/alerts` | `/api/pro/alerts` | ✅ déjà présent sous `/api/v1` |

Règle : on **ajoute** les nouveaux chemins sans supprimer les alias existants
tant que le frontend n'a pas migré. Les routes legacy `/appointments*` et les
tables `appointment_slots` / `appointment_availabilities` sont **gelées** :
elles restent lisibles pour compatibilité mais ne sont plus la cible
fonctionnelle. Aucun `migrate:fresh`, `rollback` ou suppression de table n'est
autorisé sur la base partagée.

---

## 9. Points à valider

1. **Routes de l'espace ambassadeur** : l'étape 3 couvre la liste et
   l'orientation (`/care/ambassadors`, `/care/ambassadors/request`) ainsi que
   les conversations. Faut-il une liste d'étudiants suivis, un tableau de bord
   ou des statistiques ?
2. ✅ **Champs de `GET /care/ambassadors`** : arrêtés à `id`, `pseudonym`,
   `role`, `role_label`, `is_verified`, `is_available`, `training_date`,
   `university`, `is_active`.
3. ✅ **`GET /me/space`** : ajouté à l'étape 4 comme alias de
   `GET /api/auth/me`, conservé pour compatibilité.
4. ✅ **Disclaimer** : aligné à l'étape 5 sur
   « Ce résultat est une orientation, pas un diagnostic »
   (`TestScoringService::DISCLAIMER` et `config('wellbeing.disclaimer')`).
5. **Anatomie 3D** : préciser le fournisseur, les endpoints et les variables
   d'environnement avant d'étendre le contrat.
6. ✅ **Base `{APP_URL}/api/v1`** : retenue pour Care, Ambassadeur et
   Professionnel, avec conservation des alias legacy.
7. ✅ **Escalade ambassadeur → professionnel** : implémentée à l'étape 3
   révisée (proposition ambassadeur, consentement étudiant, nouvelle
   conversation liée, notifications, audit).
8. ✅ **Disponibilité ambassadeur** : colonne additive
   `users.is_available_for_chat` (défaut `true`), filtrée dans la liste et
   l'orientation.
9. ✅ **Audit santé mentale** : table existante activée par
   `MentalHealthAuditLogger` (accès conversation, note de séance, résultat de
   test ; aucun contenu).
