# People Intelligence & Ottimizzazione Antigravity

Guida rapida in italiano su come funziona la nuova **People Intelligence**, come istruire gli LLM esterni/locali a popolare profili completi (biografici + psicologici a 6 dimensioni) e come la documentazione Antigravity riduce il consumo di token.

---

## 1. Come funziona People Intelligence

La sezione **`Life OS -> People Intelligence`** (`/journals/{slug}/people`) consolida ogni traccia storica disponibile su una persona:

- **Giorni documentati** (`journal_entry_person` pivot **più** menzioni recuperate automaticamente nelle note `rich_texts` non ancora linkate).
- **Eventi di vita** (`LifeEvent` collegati via `life_event_entities` **più** menzioni testuali deduplicate).
- **Interazioni dirette** (`SocialInteraction`: telefonate, WhatsApp, SMS, incontri dal vivo).
- **Totale interazioni documentate** = `giorni documentati + life events + comunicazioni dirette` (evita il falso bug in cui un partner di 4 anni risultava con sole 5 interazioni).
- **Arco storico multi-anno cliccabile** (`2017 → 2026`) + **esploratore storico completo paginato** (filtri per anno, mese, intervallo date, parola chiave, tipo `entry|event|interaction|positive|friction`, ordinamento cronologico crescente/decrescente).
- **Matrice di influenza persone vicine (Co-Presenza):** misura statisticamente come cambiano umore e tasso di attrito nei giorni in cui compaiono insieme Persona A e Persona B rispetto ai giorni con Persona A da sola.
- **Auto-mining dalle note:** estrae automaticamente indizi su familiari/stesso cognome/ex, animali, figli, modi di scrivere e possibili discrepanze parole vs azioni (mostrati come indizi da verificare).

---

## 2. Come far popolare il profilo agli LLM (REST, Bulk & MCP)

Tutte le istruzioni sono pubblicate automaticamente in **`GET /llm/{accessKey}`**, in `/docs/llm` e nella descrizione dei tool MCP:

- **Lettura:**
  - `GET /llm/{accessKey}/people` — elenco con conteggi reali e `%` di completezza.
  - `GET /llm/{accessKey}/people/{id_or_name}?year=2024&page=1` — dossier completo + storia paginata.
  - MCP tool: `get_people_intelligence`.
- **Scrittura / Merge (non distruttivo con `merge: true`):**
  - `POST|PUT /llm/{accessKey}/people` (singolo o batch `{"people": [...]}`).
  - `PUT|POST /llm/{accessKey}/people/{id_or_name}`.
  - `POST /llm/{accessKey}/bulk` con chiave opzionale `"people_profiles": [...]`.
  - MCP tool: `upsert_person_dossier`.

### Prompt pronto per l'LLM che popola il DB
```text
Quando analizzi chat (WhatsApp, SMS, Telegram, email), audio, foto o note diario riguardanti una persona,
aggiorna anche il suo dossier in People Intelligence tramite MCP `upsert_person_dossier` o `POST {LLM_BASE_URL}/people`
(sempre con `"merge": true` per non sovrascrivere fatti già confermati).

Regola anti-allucinazione:
- Inserisci dati biografici (partner/coniuge, figli, genitori, fratelli, animali, lavoro, città, compleanno) SOLO se esplicitamente presenti nelle fonti.
- Cita sempre date concrete `YYYY-MM-DD` e distingui fatti osservati da ipotesi psicologiche.

Estrai:
1. Identità canonica & `aliases` (soprannomi, nomi salvati in rubrica/chat).
2. `biographical`: relationship_role, relationship_status, relationship_duration_summary, birth_date_or_age, city_or_residence, occupation, spouse_or_partner, children, parents, siblings_and_relatives, pets, important_dates_and_preferences.
3. `psychological.writing_and_communication_style`: registro, lunghezza messaggi, vocali vs testo, tempi di risposta, ironia, passivo-aggressività, blocchi/silenzi, cambio tono sotto stress.
4. `psychological.behavioral_patterns`: reazioni ricorrenti, gestione conflitti/riparazione, meccanismi di difesa, cicli emotivi.
5. `psychological.words_vs_actions`: array di `{date, stated, action, alignment, note}` confrontando affermazioni/promesse con i comportamenti reali.
6. `psychological.external_influences`: array di `{person, relation, effect, dates}` descrivendo come familiari, ex o amici influenzano decisioni, umore o atteggiamenti.
7. `psychological.values_needs_fears`: valori dichiarati vs reali, bisogni emotivi, insicurezze.
8. `psychological.interaction_playbook`: optimal_approach, what_works, what_to_avoid, healthy_boundaries.
```

---

## 3. Documentazione e Skill per Antigravity (risparmio token)

Per evitare che Antigravity riscansioni tutto il repository ad ogni richiesta sono stati aggiunti:

1. **`AGENTS.md` (sezione `Antigravity Fast-Map`)** — caricato sempre, contiene la mappa esatta dei file chiave, i vincoli critici (colonne cifrate `Module*`, mancanza di PHP locale, strict lazy loading, esclusioni `rsync`).
2. **`.agents/skills/journalos-architecture/SKILL.md`** — caricata *on-demand* solo quando si lavora su People Intelligence, Grafo, Timeline, LLM o MCP.
3. **`.agents/skills/journalos-vm-and-android/SKILL.md`** — caricata *on-demand* solo quando si fa deploy su `192.168.33.170`, backup DB, test remoti o build dell'APK Android.
