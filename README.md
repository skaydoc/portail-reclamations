# Portail de réclamations

Ce prototype pédagogique illustre le traitement des réclamations pour des services d’eau et d’électricité. Un client dépose un dossier et échange avec un agent. L’administration suit les statuts et produit des rapports PDF. La vitrine, le chat temps réel et l’assistant conversationnel peuvent se lancer séparément.

## Vitrine et espace client

Depuis ce dossier, lancer `php -S 127.0.0.1:8000`, puis ouvrir `http://127.0.0.1:8000/index.html`. La vitrine fonctionne ainsi. L’inscription, la connexion et les réclamations utilisent MySQL et les extensions PHP `mysqli` et `pdo_mysql`. Le schéma MySQL d’origine manque. Ces parcours nécessitent une base compatible, avec les tables utilisées par `register.php`, `api/`, `client/` et `admin/`.

Avant de lancer le serveur pour ces parcours, renseigner dans PowerShell les variables du compte dédié à la démonstration.

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_NAME = 'srm'
$env:DB_USER = 'reclamations_app'
$env:DB_PASSWORD = [System.Net.NetworkCredential]::new('', (Read-Host 'Mot de passe MySQL' -AsSecureString)).Password
php -S 127.0.0.1:8000
```

## Services facultatifs

- **Chat client-agent.** Activer l’extension PHP `sockets`, puis lancer `php websocket-server.php` depuis une seconde console disposant des mêmes variables SQL. Le navigateur se connecte au port 8080. Le script utilise directement les sockets PHP. Le manifeste Composer fourni décrit également Ratchet.
- **Assistant conversationnel.** Dans un environnement virtuel Python, exécuter `python -m pip install -r requirements.txt`. Définir `GROQ_API_KEY` dans l’environnement puis lancer `python app.py`. Le service écoute sur le port 5000. `GET /health` vérifie le processus et `POST /chat` transmet le texte de la conversation à Groq. Pour une démonstration, utiliser des messages fictifs.
- **Rapports.** `admin/rapports.php` crée les PDF avec FPDF. La notice de la bibliothèque se trouve dans `admin/fpdf/license.txt`.

Les pièces jointes (`data/`), les rapports générés (`admin/reports/`) et les portraits téléversés restent locaux. L’usage des marques et des illustrations de l’organisme dans une redistribution reste à confirmer.

## Licence

La licence MIT couvre les contributions dont Aymane Harriga détient les droits. Les contributions des coauteurs, les supports de cours, les dépendances et les médias conservent leurs propres conditions. Avant redistribution, confirmer les droits des éléments tiers dont la licence reste indéterminée. [Texte de la licence MIT](LICENSE).
