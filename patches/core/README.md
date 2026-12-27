# Patchs cœur 20.0-mmi

Diff depuis Dolibarr 20.0 officiel vers le fork `20.0-mmi-merge`.
Voir la section « Prérequis cœur (fork MMI) » du README du module et
`.mmi-pm/docs/migration/prerequis-coeur-modules.md`.

Les patchs sont fournis comme référence : ils ne sont pas appliqués
automatiquement par l’administration du module.

## Convention par version Dolibarr

Les patchs sont ranges par version Dolibarr cible : `patches/core/<X.Y>/htdocs/.../<fichier>.patch`
(ici `20.0/`). Un patch est le diff entre Dolibarr officiel de la version et le fork MMI.
L'ancien emplacement `patches/core/htdocs/...` reste lu pour compatibilite (20.0).

`mmicommon/scripts/mmicommon_core_patches.php` lit la version dans `htdocs/filefunc.inc.php`
(`DOL_VERSION`, ex. `20.0.5` -> `20.0`) ; `--version=X.Y` pour forcer.

Regle : un module MMI declare dans son `patches/core/<version>/` tout fichier coeur dont il
depend ; les hooks transverses (plusieurs modules ou modules tiers) sont declares dans
`mmicommon` (socle commun).
