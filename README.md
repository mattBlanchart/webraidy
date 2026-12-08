# Web-rAIdy - LLM Markdown Exposer

**Plugin WordPress** qui expose le contenu de votre site sous forme optimisée pour les LLMs et agents IA, via la négociation de contenu HTTP.

## 📋 Fonctionnalités

- **Négociation de contenu HTTP** : Servez HTML ou Markdown à partir de la même URL
- **Markdown optimisé pour LLM** : Nettoyage des éléments inutiles (menus, scripts, tracking)
- **Cache intelligente** : Stockage dans `wp-content/cache/web-raidy/`
- **Découverte des contenus** : Index Markdown `/llms.txt` des 100 contenus publics les plus récents
- **Headers HTTP Link** : Découverte de l'index et de la version Markdown
- **Content Signals** : Préférences d'utilisation du contenu dans le `robots.txt` virtuel

## 🚀 Exemple d'utilisation

### Requête HTML (par défaut)

```bash
curl https://example.com/articles/mon-article
# Retourne HTML
```

### Requête Markdown

```bash
curl -H "Accept: text/markdown" https://example.com/articles/mon-article
# Retourne Markdown optimisé pour LLM
```

### Index du site pour les agents

```bash
curl https://example.com/llms.txt
# Retourne un index Markdown des contenus publics sans mot de passe
```

Les liens de l'index donnent directement accès au Markdown via le paramètre
`web_raidy_format=markdown`. La négociation par l'en-tête `Accept` reste disponible
sur les URL habituelles.

## 🔧 Installation

1. Copiez le dossier `web-raidy` dans `wp-content/plugins/`
2. Activez le plugin dans WordPress
3. Exécutez `composer install` dans le dossier du plugin pour installer les dépendances
4. Configurez les paramètres dans **Paramètres → Web-rAIdy**

Les anciens réglages ne sont pas repris : configurez-les à nouveau après l'installation.

### Dépendances

- PHP 8.1+
- Composer (pour `league/html-to-markdown`)

## 📁 Structure

```
web-raidy/
├── web-raidy.php              # Point d'entrée principal
├── install.php            # Script d'installation
├── uninstall.php          # Script de désinstallation
├── composer.json          # Dépendances Composer
├── includes/
│   ├── class-web-raidy-loader.php           # Gestionnaire des hooks
│   ├── class-web-raidy-cacher.php           # Système de cache
│   ├── class-web-raidy-converter.php        # HTML → Markdown
│   ├── class-web-raidy-content-negotiator.php  # Négociation HTTP
│   ├── class-web-raidy-llms-index.php        # Index llms.txt
│   └── class-web-raidy-admin.php            # Interface admin
└── README.md
```

## 🔐 Sécurité

- Seuls les contenus `publish` sont exposés
- Respect des permissions WordPress
- Protection contre l'accès direct aux fichiers de cache
- Échappement de toutes les sorties

## 📝 Configuration

### Types de contenu

Par défaut, les articles et pages sont exposés. Vous pouvez ajouter vos Custom Post Types dans les paramètres.

### Cache

Le cache est activé par défaut et s'invalid automatiquement lors des modifications.

### Découverte et accès

- `/llms.txt` fournit un index Markdown limité aux 100 contenus publics les plus récents
  des types configurés, hors contenus protégés par mot de passe.
- La négociation Markdown fonctionne pour les contenus individuels configurés et la
  page d'accueil affichant les derniers articles.

### Content Signals

Dans **Paramètres → Web-rAIdy**, choisissez indépendamment les préférences pour la
recherche, l'utilisation du contenu dans les réponses IA et l'entraînement des modèles.
Chaque choix est initialement « sans préférence ». Les valeurs sélectionnées sont
ajoutées au `robots.txt` généré par WordPress, sans modifier les règles existantes.

Si un fichier physique `robots.txt` est servi à la place, le plugin ne peut pas le
modifier. Si une directive `Content-signal` existe déjà dans la réponse générée,
les signaux du plugin ne sont pas ajoutés afin d'éviter les contradictions.
Vérifiez le `robots.txt` public après enregistrement et videz le cache si nécessaire.
Les signaux expriment des préférences volontaires : ils ne bloquent pas les robots.

### Tests

Avec PHP 8.1 ou ultérieur : `php tests/agent-readiness-test.php`.

## 🤝 Auteur

Développé par [Matthieu Blanchart](https://www.linkedin.com/in/matthieublanchart/) pour la communauté WordPress avec ❤️

## 📄 License

GPL v2 ou ultérieure