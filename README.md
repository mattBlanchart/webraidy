# rAidy - LLM Markdown Exposer

**Plugin WordPress** qui expose le contenu de votre site sous forme optimisée pour les LLMs et agents IA, via la négociation de contenu HTTP.

## 📋 Fonctionnalités

- **Négociation de contenu HTTP** : Servez HTML ou Markdown à partir de la même URL
- **Markdown optimisé pour LLM** : Nettoyage des éléments inutiles (menus, scripts, tracking)
- **Cache intelligente** : Stockage dans `wp-content/cache/raidy/`
- **Manifeste JSON** : Endpoint `/llm.txt` pour découverte globale
- **Headers HTTP Link** : Découverte automatique de la version Markdown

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

### Manifeste du site

```bash
curl https://example.com/llm.txt
# Retourne JSON avec tous les contenus exposés
```

## 🔧 Installation

1. Copiez le dossier `raidy` dans `wp-content/plugins/`
2. Activez le plugin dans WordPress
3. Exécutez `composer install` dans le dossier du plugin pour installer les dépendances
4. Configurez les paramètres dans **Paramètres → rAidy**

### Dépendances

- PHP 8.1+
- Composer (pour `league/html-to-markdown`)

## 📁 Structure

```
raidy/
├── raidy.php              # Point d'entrée principal
├── install.php            # Script d'installation
├── uninstall.php          # Script de désinstallation
├── composer.json          # Dépendances Composer
├── includes/
│   ├── class-raidy-loader.php           # Gestionnaire des hooks
│   ├── class-raidy-cacher.php           # Système de cache
│   ├── class-raidy-converter.php        # HTML → Markdown
│   ├── class-raidy-content-negotiator.php  # Négociation HTTP
│   └── class-raidy-admin.php            # Interface admin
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

### llm.txt

Format JSON avec :
- Nom du site, description
- Liste des contenus avec titre, URL, type, dates, catégories, tags

## 🤝 Auteur

Développé par [Matthieu Blanchart](https://www.linkedin.com/in/matthieublanchart/) pour la communauté WordPress avec ❤️

## 📄 License

GPL v2 ou ultérieure