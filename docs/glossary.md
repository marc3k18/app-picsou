# Glossary

Picsou's database schema and PHP identifiers use French domain vocabulary. This table maps the main terms.

| French | English | Notes |
|---|---|---|
| `compte`, `comptes` | account, accounts | Types: `cheque` (chequing), `epargne` (savings), `carte` (credit card), `pret` (loan), `placement` (investment) |
| `solde` | balance | `solde vu à la banque`: balance seen at the bank, used to reconcile |
| `ancre` | anchor | Starting balance from which the computed balance is derived |
| `transaction`, `ligne` | transaction, line | `lignes_comptees`: view of the transactions that count in sums |
| `saisie` | manual entry | Entered on the phone. Transaction `mode`: `carte` (debit or credit card), `comptant` (cash), `banque` (imported line) |
| `jumelage`, `jumeler` | matching, to match | Linking a manual entry to the bank line it corresponds to |
| `appariement`, `apparier` | pairing, to pair | Linking the two legs of a transfer between tracked accounts |
| `virement` | transfer | |
| `paiement_carte` | credit card payment | |
| `remboursement` | refund | |
| `depense`, `revenu` | expense, income | Transaction natures |
| `nature` | nature | Kind of transaction: expense, income, transfer, card payment, refund |
| `categorie`, `groupe` | category, group | Groups: `enveloppe`, `fixe`, `variable`, `dette`, `epargne`, `revenu` |
| `enveloppe` | envelope | A budgeted category with carry-over |
| `report` | carry-over | Always recomputed, never stored |
| `budget` | budget | Planned amount for a category and a period |
| `periode` | period | `YYYY-MM` (month) or `YYYY` (year) |
| `disponible` | available amount | "Available today" on the home screen |
| `reste` | remaining | |
| `entree`, `sortie` | inflow (income), outflow | `prochaine entrée`: next expected income |
| `recurrence` | recurring item | Expected bill or income; `frequence`: `semaine`, `deux_semaines`, `mois`... |
| `echeancier` | schedule | Expected inflows and outflows over a range of dates |
| `regle` | classification rule | Matches a merchant text or a bank category |
| `marchand` | merchant | |
| `empreinte` | fingerprint | Used to detect duplicates on import |
| `fenetre` | window | Date range re-read during a sync |
| `disparue` | disappeared | A line missing from a later sync |
| `import`, `importer` | import, importer | |
| `rapprochement`, `concilié` | reconciliation, reconciled | |
| `reglage`, `reglages` | setting, settings | Stored in the database, read only through `reglage()` |
| `journal`, `journaliser` | log, to log | `journal_modifs`: audit log of changes |
| `usager` | user | Single user, id 1 |
| `clé d'accès` | passkey | WebAuthn |
| `mot de passe de secours` | backup password | |
| `bilan` | monthly summary | |
| `flux` | cash flow | Sankey diagram of the month |
| `placement`, `relevé` | investment, statement | |
| `dette` | debt | |
| `valeur nette`, `avoir` | net worth | |
| `essai` | test, dry run | `--essai` flag: show what would happen without writing |
| `vue`, `vues` | view, views | HTML rendering functions |
| `données`, `écritures`, `calculs` | data (reads), writes, calculations | Names of the three main source files |
