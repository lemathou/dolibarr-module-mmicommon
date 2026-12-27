<?php

// Parametres de mmicommon. Source unique pour le setup et l'activation.
$arrayofparameters = array(
	'MMI_CORE_SOCIETE_LIST_NOTE_PRIVATE'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1),
	'MMI_CORE_EXPEDITION_LIST_NOTE_PRIVATE'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1),
	'MMI_CORE_UNACCENT_STRIP_COMBINING'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1),
	'MMI_RECEPTION_PDF_ADDRESS_SOURCE'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1),
	'MMICORE_UPDATE_NOTE_TRIGGER_UPDATE' => array('type' => 'yesno', 'enabled' => 1, 'default' => 0),
	'MMICORE_UPDATE_NOTE_TRIGGER_UPDATE_LIST' => array('type' => 'textarea', 'enabled' => 1, 'default' => ''),
	'MMICORE_SHOW_PICTO_NOTE' => array('type' => 'yesno', 'enabled' => 1, 'default' => 0),
	'MMICORE_SHOW_PICTO_NOTE_COLOR' => array('type' => 'text', 'enabled' => 1, 'default' => '#999'),
	'MMICORE_MERGE_THIRDPARTY_BUYPRICE_TRIGGERS' => array('type' => 'yesno', 'enabled' => 1, 'default' => 0),
	'MAIN_USE_XML_TAGS' => array('type' => 'yesno', 'enabled' => 1, 'default' => 0),
);
