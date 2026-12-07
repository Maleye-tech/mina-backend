# Documentation Technique - Module Coach IA (Mina Med Student)

## 1. Vue d'ensemble
Le module **Coach IA** est un tuteur pédagogique intelligent intégré à *Mina Med Student*. Il permet aux étudiants en médecine et sciences de la santé d'Afrique francophone de dialoguer en temps réel avec un assistant virtuel (propulsé par **Bakeli AI**) pour expliquer des cours, structurer des révisions et analyser leurs méthodes d'apprentissage.

---

## 2. Architecture Technique
- **Backend** : Laravel (Module `Coach`, contrôleur `CoachController`, service `BakeliAiService`).
- **Frontend** : React / TypeScript / Vite (`CoachPage.tsx`, service `coachesService.ts`).
- **Modèle de données** : 
  - `coach_sessions` : Stocke les sessions de discussion par utilisateur (`user_id`, `title`, `last_message_at`).
  - `coach_messages` : Stocke les messages échangés (`coach_session_id`, `role`, `body`).

---

## 3. Flux de Communication (Parcours d'un message)
1. **Frontend** : L'étudiant saisit sa question dans `CoachPage.tsx`.
2. **Requête API** : Appel `POST /api/v1/coach/sessions/{session}/messages` avec le message.
3. **Persistance (User)** : Enregistrement du message utilisateur dans la table `coach_messages`.
4. **Contextualisation Pédagogique** : Récupération automatique du profil de l'étudiant et de ses statistiques/points faibles via `ProgressService`.
5. **Appel Bakeli AI** : `BakeliAiService` envoie un payload OpenAI-compatible (`/v1/chat`) incluant :
   - Le prompt système contextualisé (niveau, filière, points faibles).
   - L'historique des derniers messages de la session.
   - Le message courant.
6. **Persistance (Assistant)** : Enregistrement de la réponse de l'assistant dans la table `coach_messages`.
7. **Affichage Frontend** : Rendu Markdown formaté de la réponse dans l'interface de chat.

---

## 4. Configuration Environnement (.env)
Pour activer le Coach IA en environnement de développement ou de production, configurez les variables suivantes dans votre fichier `.env` :

```env
BAKELI_AI_URL=https://ai.bakeli.tech
BAKELI_AI_API_KEY=votre_cle_api_bakeli
BAKELI_AI_MODEL=openai/gpt-oss-20b
BAKELI_AI_TIMEOUT=30
```

---

## 5. Sécurité & Conformité
- **Isolation des données** : Chaque étudiant n'accède qu'à ses propres sessions et messages.
- **Sécurité des clés** : La clé API Bakeli AI réside exclusivement côté serveur (`.env`), jamais exposée au frontend.
- **Limitation de débit** : Les routes de chat sont protégées par un middleware `throttle:30,1`.
- **Règles médicales** : Le prompt système interdit formellement à l'IA d'émettre des diagnostics médicaux.
