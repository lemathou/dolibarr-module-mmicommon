# MMICommon — Socle commun des modules MMI : configuration, pages d'accueil, helpers et classes utilitaires.

> Module Dolibarr **MMICommon** (version 1.2), branche `20.0`.

## Fonctionnalités

### Professional IDs of French overseas territories

Dolibarr names the professional IDs of a third party after its country, and only France (FR) has SIREN / SIRET / NAF-APE labels: a third party in French Guiana (GF) gets "Prof Id 1..6". When enabled, the module copies the FR labels to the territories registered in the INSEE SIRENE register — GF, YT, BL, MF, PM, plus GP, MQ, RE preventively — as translation overrides (Setup > Translation, languages fr_FR, en_US and the default language) and enables translation overrides. Disabling the module removes them; overrides edited by hand are kept. To refresh them after a Dolibarr upgrade, disable then enable the module.

Tests: `php test/unit/mmi_profid_test.php` and `php test/integration/mmi_profid_db_test.php <htdocs dir>` (runs in a rolled back transaction).
### Fonctionnalités principales

- Renderer de configuration partagé `admin/mmisetup_1.inc.php` : champs `securekey` masqués, bouton « Révéler » (RM3580), sauvegarde sûre.
- Page « à propos » commune (`admin/mmiabout_1.inc.php`) et template de module (`inc/tpl/module.tpl.php`).
- Pages d'accueil MMI (`lib/mmi_home.lib.php` : MMIHomeHeader/Footer/Links/Block), utilisées par mmipayments, mmishipping et mmiyounited.
- Classes utilitaires : prix (`mmi_prices`), dates (`mmi_date`), statistiques (`mmi_stats`), singleton, générique, actions, API PrestaSync.
- Triggers communs (`MMITriggers`), onglets produit/projet, actions de commentaires.
- Helpers `lib/mmi_1.lib.php` et `lib/mmicommon.lib.php`.
- Dépendance obligatoire de tous les modules MMI.

### Setup pages of MMI modules: sections and tabs

Every MMI module setup page (`admin/setup.php`) declares its parameters in `$arrayofparameters`, ideally in `core/parameters.inc.php` (also read when the module is enabled), and renders them with `mmicommon/admin/mmisetup_1.inc.php`. An entry of type `separator` starts a section.

A long page can be split into tabs by declaring `$arrayofparametertabs` next to it, and naming the tab on the separators:

```php
$arrayofparametertabs = array(
	'general' => array('label' => 'MyModuleTabGeneral'),            // label = lang key
	'stock'   => array('label' => 'MyModuleTabStock', 'enabled' => 1),
);
$arrayofparameters = array(
	'MYMODULE_GENERAL' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'general'),
	'MYMODULE_OPTION'  => array('type' => 'yesno', 'enabled' => 1),
	'MYMODULE_STOCK'   => array('type' => 'separator', 'enabled' => 1, 'tab' => 'stock'),
	'MYMODULE_ALERT'   => array('type' => 'yesno', 'enabled' => 1),
	'MYMODULE_OTHER'   => array('type' => 'yesno', 'enabled' => 1, 'tab' => 'general'), // explicit override
);
```

Rules: parameters before the first tabbed separator go to the first tab; a separator without tab (or naming an unknown tab) keeps the current tab; a tab without any enabled parameter is hidden. The edit form and the save only cover the current tab (`setup.php?tab=<key>`). The format stays flat on purpose: an older mmicommon ignores the `tab` keys and shows the whole list.
### Pages

- `admin/about.php`
- `admin/setup.php`

### Configuration

| Constante | Type | Rôle |
|---|---|---|
| `MMICORE_UPDATE_NOTE_TRIGGER_UPDATE` | yesno | Déclencher le trigger de mise à jour de l'objet lorsqu'on met à jour une note |
| `MMICORE_UPDATE_NOTE_TRIGGER_UPDATE_LIST` | textarea | Liste des types d'objet sur lesquels on déclenche le trigger en cas de mise à jour de note (un par ligne) |
| `MMICORE_SHOW_PICTO_NOTE` | yesno | Afficher un picto warning sur les liens client si on a une note privée, et l'afficher dans la popup |
| `MMICORE_SHOW_PICTO_NOTE_COLOR` | text | Couleur du picto warning (#999 par défaut) |
| `MMICORE_MERGE_THIRDPARTY_BUYPRICE_TRIGGERS` | yesno | Fusion de tiers : déclencher les triggers sur les prix d'achat déplacés (met à jour le fournisseur par défaut des produits et notifie la synchro ; refuse la fusion en cas de réf fournisseur en double) |
| `MAIN_USE_XML_TAGS` | yesno | Utiliser des balises XML (<br /> au lieu de <br > par exemple) |

### Triggers

- `core/triggers/MMITriggers.class.php`

### Classes et composants

- `class/mmi_actions.class.php`
- `class/mmi_common.class.php`
- `class/mmi_date.class.php`
- `class/mmi_delayed.class.php`
- `class/mmi_generic.class.php`
- `class/mmi_prestasyncapi.class.php`
- `class/mmi_prices.class.php`
- `class/mmi_singleton.class.php`
- `class/mmi_singleton.trait.php`
- `class/mmi_stats.class.php`
- `inc/tpl/module.tpl.php`
- `inc/tpl/moduleindex.tpl.php`
- `lib/mmi_1.lib.php`
- `lib/mmi_home.lib.php`
- `lib/mmicommon.lib.php`

## Prérequis

- Dolibarr >= 14.0 (branche `20.0` : Dolibarr 20.0).

## Installation

1. Copier le module dans `htdocs/custom/mmicommon` :

   ```sh
   cd htdocs/custom
   git clone <dépôt> mmicommon
   ```

2. Dans Dolibarr : **Configuration → Modules**, activer d'abord `mmicommon`, puis ce module.
3. Vérifier les permissions dans la fiche des utilisateurs concernés.

## Licence

GPLv3 ou ultérieure — voir `COPYING`. Documentation sous GFDL.

## Changelog

Voir [CHANGELOG.md](CHANGELOG.md) (évolutions datées).

## Prérequis cœur (fork MMI)

Ce module nécessite des modifications du cœur Dolibarr, déclarées dans `patches/core/` (voir `patches/core/README.md`) :

- `htdocs/admin/sms.php`
- `htdocs/core/actions_setmoduleoptions.inc.php`
- `htdocs/core/class/CSMSFile.class.php`
- `htdocs/core/db/Database.interface.php`
- `htdocs/core/db/mysqli.class.php`
- `htdocs/core/lib/ajax.lib.php`
- `htdocs/core/lib/functions.lib.php`
- `htdocs/core/tpl/objectline_view.tpl.php`
- `htdocs/expedition/list.php`
- `htdocs/fourn/class/fournisseur.commande.class.php`
- `htdocs/fourn/commande/dispatch.php`
- `htdocs/product/class/product.class.php`
- `htdocs/product/stock/class/mouvementstock.class.php`
- `htdocs/societe/list.php`

Sur une instance qui n'est pas le fork MMI, appliquer ces patchs avant d'activer le module.
Contrôle : `php htdocs/custom/mmicommon/scripts/mmicommon_core_patches.php --check`.
Référence : `.mmi-pm/docs/migration/prerequis-coeur-modules.md`.
