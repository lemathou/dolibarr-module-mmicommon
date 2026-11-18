# CHANGELOG MMICOMMON FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.0

Initial version

Basic helper classes :
* mmi_common : Common useful helpers
* mmi_actions : basic config for actions
* mmi_delayed : for delayed actions when script stops (using __destruct)
* mmi_generic : generic base class with init and loadlang
* mmi_singleton : generic singleton class

## 1.1

New helper classes :
* mmi_prices : helpers to display prices
* mmi_stats : helpers for basic statistics : Median, Quartile, etc.

# 1.2

New setup option :
* multiarray : possibility to select multiple options from a list
# 1.3

Professional ID labels for French overseas territories (RM3803) :
* third parties located in French Guiana (GF), Mayotte (YT), Saint-Barthélemy (BL), Saint-Martin (MF), Saint-Pierre-and-Miquelon (PM) — and, preventively, Guadeloupe (GP), Martinique (MQ), Réunion (RE) — now show SIREN / SIRET / NAF-APE / RCS-RM / EORI like mainland France, instead of the generic "Prof Id 1..6"
* labels copied from the FR ones of the core lang files (fr_FR, en_US, default language) and installed as translation overrides (Setup > Translation) when the module is enabled, removed when it is disabled ; hand-edited overrides are kept
* New Caledonia, French Polynesia and Wallis-and-Futuna excluded (own registers : RIDET, TAHITI number)
