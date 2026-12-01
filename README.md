# MMICOMMON FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Features

Description of the module...

### Professional IDs of French overseas territories

Dolibarr names the professional IDs of a third party after its country, and only France (FR) has SIREN / SIRET / NAF-APE labels: a third party in French Guiana (GF) gets "Prof Id 1..6". When enabled, the module copies the FR labels to the territories registered in the INSEE SIRENE register — GF, YT, BL, MF, PM, plus GP, MQ, RE preventively — as translation overrides (Setup > Translation, languages fr_FR, en_US and the default language) and enables translation overrides. Disabling the module removes them; overrides edited by hand are kept. To refresh them after a Dolibarr upgrade, disable then enable the module.

Tests: `php test/unit/mmi_profid_test.php` and `php test/integration/mmi_profid_db_test.php <htdocs dir>` (runs in a rolled back transaction).

<!--
![Screenshot mmicommon](img/screenshot_mmicommon.png?raw=true "MMICommon"){imgmd}
-->

Other external modules are available on [Dolistore.com](https://www.dolistore.com).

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

## Translations

Translations can be completed manually by editing files into directories *langs*.

<!--
This module contains also a sample configuration for Transifex, under the hidden directory [.tx](.tx), so it is possible to manage translation using this service.

For more informations, see the [translator's documentation](https://wiki.dolibarr.org/index.php/Translator_documentation).

There is a [Transifex project](https://transifex.com/projects/p/dolibarr-module-template) for this module.
-->

<!--

## Installation

### From the ZIP file and GUI interface

- If you get the module in a zip file (like when downloading it from the market place [Dolistore](https://www.dolistore.com)), go into
menu ```Home - Setup - Modules - Deploy external module``` and upload the zip file.

Note: If this screen tell you there is no custom directory, check your setup is correct:

- In your Dolibarr installation directory, edit the ```htdocs/conf/conf.php``` file and check that following lines are not commented:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Uncomment them if necessary (delete the leading ```//```) and assign a sensible value according to your Dolibarr installation

    For example :

    - UNIX:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = '/var/www/Dolibarr/htdocs/custom';
        ```

    - Windows:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = 'C:/My Web Sites/Dolibarr/htdocs/custom';
        ```

### From a GIT repository

- Clone the repository in ```$dolibarr_main_document_root_alt/mmicommon```

```sh
cd ....../custom
git clone git@github.com:gitlogin/mmicommon.git mmicommon
```

### <a name="final_steps"></a>Final steps

From your browser:

  - Log into Dolibarr as a super-administrator
  - Go to "Setup" -> "Modules"
  - You should now be able to find and enable the module

-->

## Licenses

### Main code

GPLv3 or (at your option) any later version. See file COPYING for more information.

### Documentation

All texts and readmes are licensed under GFDL.
