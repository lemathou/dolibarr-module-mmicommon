<?php

if (!defined('DOL_VERSION'))
	die('Dolibarr must be loaded');
if (empty($modulename))
	die('Dolibarr module name must be specified');

global $langs, $user;

// Access control
if (!$user->admin) {
	accessforbidden();
}

$help_url = '';
$page_name = $modulename."Setup";
$page_title = $modulename."SetupPage";

// Libraries
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
dol_include_once('mmicommon/lib/mmi_1.lib.php');
//require_once "../class/myclass.class.php";

// Translations
$langs->loadLangs(array("admin", $modulecontext));
$langs->load("mmicommon@mmicommon");

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');

$value = GETPOST('value', 'alpha');
$label = GETPOST('label', 'alpha');
$scandir = GETPOST('scan_dir', 'alpha');
$type = 'myobject';

$error = 0;
$setupnotempty = 0;

$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);

// Normalise les parametres sans 'type' (evite les warnings PHP 8 au rendu).
if (!empty($arrayofparameters) && is_array($arrayofparameters)) {
	foreach ($arrayofparameters as $k => $v) {
		if (!isset($arrayofparameters[$k]['type'])) {
			$arrayofparameters[$k]['type'] = '';
		}
	}
}
// Setup tabs (RM4001): optional $arrayofparametertabs declared next to $arrayofparameters.
// Only the current tab parameters are kept, for display AND update: the core update
// (actions_setmoduleoptions) only writes posted keys, so other tabs are never touched.
dol_include_once('mmicommon/lib/mmi_parameters.lib.php');
if (!isset($arrayofparametertabs) || !is_array($arrayofparametertabs)) {
	$arrayofparametertabs = array();
}
if (!isset($arrayofparameters) || !is_array($arrayofparameters)) {
	$arrayofparameters = array();
}
$mmisetuptabs = mmi_parameters_tabs($arrayofparametertabs, $arrayofparameters);
$mmisetuptab = mmi_parameters_current_tab($mmisetuptabs, GETPOST('tab', 'aZ09'));
$arrayofparameters = mmi_parameters_filter_tab($arrayofparameters, $arrayofparametertabs, $mmisetuptab);
$mmisetuptabparam = ($mmisetuptab !== '' ? '&tab='.urlencode($mmisetuptab) : '');

/*
 * Actions
 */

// Secrets (securekey) : ne jamais ecraser une valeur par du vide, et ne pas
// passer par le sanitizer du core (GETPOST 'alpha' supprime - _ . etc.).
if ($action == 'update' && !empty($arrayofparameters) && is_array($arrayofparameters) && !empty($user->admin)) {
	foreach ($arrayofparameters as $constname => $val) {
		if ($val['type'] != 'securekey') {
			continue;
		}
		$newvalue = isset($_POST[$constname]) ? trim((string) $_POST[$constname]) : '';
		if ($newvalue !== '') {
			$res = dolibarr_set_const($db, $constname, $newvalue, 'chaine', 0, '', $conf->entity);
			if (!($res > 0)) {
				$error++;
			}
		}
		unset($_POST[$constname], $_GET[$constname], $_REQUEST[$constname]);
	}
}

 if ((float) DOL_VERSION >= 6) {
	include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';
}

if ($action == 'updateMask') {
	$maskconst = GETPOST('maskconst', 'alpha');
	$maskvalue = GETPOST('maskvalue', 'alpha');

	if ($maskconst) {
		$res = dolibarr_set_const($db, $maskconst, $maskvalue, 'chaine', 0, '', $conf->entity);
		if (!($res > 0)) {
			$error++;
		}
	}

	if (!$error) {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	} else {
		setEventMessages($langs->trans("Error"), null, 'errors');
	}
} elseif ($action == 'specimen') {
	$modele = GETPOST('module', 'alpha');
	$tmpobjectkey = GETPOST('object');

	$tmpobject = new $tmpobjectkey($db);
	$tmpobject->initAsSpecimen();

	// Search template files
	$file = ''; $classname = ''; $filefound = 0;
	$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);
	foreach ($dirmodels as $reldir) {
		$file = dol_buildpath($reldir."core/modules/".$module_name."/oc/pdf_".$modele."_".strtolower($tmpobjectkey).".modules.php", 0);
		if (file_exists($file)) {
			$filefound = 1;
			$classname = "pdf_".$modele;
			break;
		}
	}

	if ($filefound) {
		require_once $file;

		$module = new $classname($db);

		if ($module->write_file($tmpobject, $langs) > 0) {
			header("Location: ".DOL_URL_ROOT."/document.php?modulepart=".strtolower($tmpobjectkey)."&file=SPECIMEN.pdf");
			return;
		} else {
			setEventMessages($module->error, null, 'errors');
			dol_syslog($module->error, LOG_ERR);
		}
	} else {
		setEventMessages($langs->trans("ErrorModuleNotFound"), null, 'errors');
		dol_syslog($langs->trans("ErrorModuleNotFound"), LOG_ERR);
	}
} elseif ($action == 'setmod') {
	// TODO Check if numbering module chosen can be activated by calling method canBeActivated
	$tmpobjectkey = GETPOST('object');
	if (!empty($tmpobjectkey)) {
		$constforval = $moduleprefix.'_'.strtoupper($tmpobjectkey)."_ADDON";
		dolibarr_set_const($db, $constforval, $value, 'chaine', 0, '', $conf->entity);
	}
} elseif ($action == 'set') {
	// Activate a model
	$ret = addDocumentModel($value, $type, $label, $scandir);
} elseif ($action == 'del') {
	$ret = delDocumentModel($value, $type);
	if ($ret > 0) {
		$tmpobjectkey = GETPOST('object');
		if (!empty($tmpobjectkey)) {
			$constforval = $moduleprefix.'_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
			if ($conf->global->$constforval == "$value") {
				dolibarr_del_const($db, $constforval, $conf->entity);
			}
		}
	}
} elseif ($action == 'setdoc') {
	// Set or unset default model
	$tmpobjectkey = GETPOST('object');
	if (!empty($tmpobjectkey)) {
		$constforval = $moduleprefix.'_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
		if (dolibarr_set_const($db, $constforval, $value, 'chaine', 0, '', $conf->entity)) {
			// The constant that was read before the new set
			// We therefore requires a variable to have a coherent view
			$conf->global->$constforval = $value;
		}

		// We disable/enable the document template (into llx_document_model table)
		$ret = delDocumentModel($value, $type);
		if ($ret > 0) {
			$ret = addDocumentModel($value, $type, $label, $scandir);
		}
	}
} elseif ($action == 'unsetdoc') {
	$tmpobjectkey = GETPOST('object');
	if (!empty($tmpobjectkey)) {
		$constforval = $moduleprefix.'_'.strtoupper($tmpobjectkey).'_ADDON_PDF';
		dolibarr_del_const($db, $constforval, $conf->entity);
	}
}



/*
 * View
 */

$form = new Form($db);

llxHeader('', $langs->trans($page_name), $help_url);

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.$langs->trans("BackToModuleList").'</a>';

print load_fiche_titre($langs->trans($page_name), $linkback, 'title_setup');

// Configuration header
$head = MMIAdminPrepareHead($mmisetuptabs);
print dol_get_fiche_head($head, ($mmisetuptab !== '' ? 'settings_'.$mmisetuptab : 'settings'), $langs->trans($page_name), -1, $modulecontext);

// Setup page goes here
echo '<span class="opacitymedium">'.$langs->trans($page_title).'</span><br><br>';


if ($action == 'edit') {
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	if ($mmisetuptab !== '') {
		print '<input type="hidden" name="tab" value="'.dol_escape_htmltag($mmisetuptab).'">';
	}

	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans("Parameter").'</td><td>'.$langs->trans("Value").'</td></tr>';

	foreach ($arrayofparameters as $constname => $val) {
		if ($val['enabled']==1) {
			$setupnotempty++;
			print '<tr class="oddeven"><td>';
			$tooltiphelp = (($langs->trans($constname . 'Tooltip') != $constname . 'Tooltip') ? $langs->trans($constname . 'Tooltip') : '');
			print '<span id="helplink'.$constname.'" class="spanforparamtooltip">'.($val['type'] == 'separator' ?'<b>' :'').$form->textwithpicto($langs->trans($constname), $tooltiphelp, 1, 'info', '', 0, 3, 'tootips'.$constname).($val['type'] == 'separator' ?'</b>' :'').'</span>';
			print '</td><td>';

			if ($val['type'] == 'textarea') {
				print '<textarea class="flat" name="'.$constname.'" id="'.$constname.'" cols="50" rows="5" wrap="soft">' . "\n";
				print $conf->global->{$constname};
				print "</textarea>\n";
			} elseif ($val['type']== 'html') {
				require_once DOL_DOCUMENT_ROOT . '/core/class/doleditor.class.php';
				$doleditor = new DolEditor($constname, $conf->global->{$constname}, '', 160, 'dolibarr_notes', '', false, false, $conf->fckeditor->enabled, ROWS_5, '90%');
				$doleditor->Create();
			} elseif ($val['type'] == 'yesno') {
				print $form->selectyesno($constname, $conf->global->{$constname}, 1);
			} elseif ($val['type'] == 'array') {
				foreach($val['list'] as &$value) {
					$value = $langs->trans($value);
				}
				print $form->selectarray($constname, $val['list'], $conf->global->{$constname});
			} elseif ($val['type'] == 'multiarray') {
				foreach($val['list'] as &$value) {
					$value = $langs->trans($value);
				}
				print $form->multiselectarray($constname, $val['list'], explode(',', $conf->global->{$constname}));
				echo '<input type="hidden" name="'.$constname.'" id="'.$constname.'_multi" value="'.$conf->global->{$constname}.'">';
				echo '<script>'."\r\n"
				.'$("#'.$constname.'").change(function(){'."\r\n"
				.'let newval = $(this).val();'."\r\n"
				.'$("#'.$constname.'_multi").val(newval);'."\r\n"
				.'})'."\r\n"
				.'</script>';
			} elseif (preg_match('/emailtemplate:/', $val['type'])) {
				include_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
				$formmail = new FormMail($db);

				$tmp = explode(':', $val['type']);
				$nboftemplates = $formmail->fetchAllEMailTemplate($tmp[1], $user, null, 1); // We set lang=null to get in priority record with no lang
				//$arraydefaultmessage = $formmail->getEMailTemplate($db, $tmp[1], $user, null, 0, 1, '');
				$arrayofmessagename = array();
				if (is_array($formmail->lines_model)) {
					foreach ($formmail->lines_model as $modelmail) {
						$moreonlabel = '';
						if (!empty($arrayofmessagename[$modelmail->label])) {
							$moreonlabel = ' <span class="opacitymedium">(' . $langs->trans("SeveralLangugeVariatFound") . ')</span>';
						}
						// The 'label' is the key that is unique if we exclude the language
						$arrayofmessagename[$modelmail->id] = $langs->trans(preg_replace('/\(|\)/', '', $modelmail->label)) . $moreonlabel;
					}
				}
				print $form->selectarray($constname, $arrayofmessagename, $conf->global->{$constname}, 'None', 0, 0, '', 0, 0, 0, '', '', 1);
			} elseif (preg_match('/category:/', $val['type'])) {
				require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
				require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
				$formother = new FormOther($db);

				$tmp = explode(':', $val['type']);
				print img_picto('', 'category', 'class="pictofixedwidth"');
				print $formother->select_categories($tmp[1],  $conf->global->{$constname}, $constname, 0, $langs->trans('CustomersProspectsCategoriesShort'));
			} elseif (preg_match('/thirdparty_type/', $val['type'])) {
				require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
				$formcompany = new FormCompany($db);
				print $formcompany->selectProspectCustomerType($conf->global->{$constname}, $constname);
			} elseif ($val['type'] == 'securekey') {
				$is_set = !empty($conf->global->{$constname});
				$posted = GETPOST($constname, 'none');
				$placeholder = $is_set ? $langs->trans("MMISetupLeaveEmptyToKeep") : $langs->trans("MMISetupEnterValue");
				print '<input type="password" class="flat" id="'.$constname.'" name="'.$constname.'" value="'.dol_escape_htmltag($posted).'" size="40" autocomplete="new-password" placeholder="'.dol_escape_htmltag($placeholder).'">';
				if ($is_set) {
					print ' <a href="#" class="butAction" id="reveal'.$constname.'" data-const="'.dol_escape_htmltag($constname).'" data-url="'.dol_escape_htmltag(dol_buildpath('/mmicommon/ajax/getconst.php', 1)).'" data-token="'.newToken().'" data-show="'.dol_escape_htmltag($langs->trans("MMISetupShow")).'" data-hide="'.dol_escape_htmltag($langs->trans("MMISetupHide")).'">'.$langs->trans("MMISetupShow").'</a>';
				}
				if (!empty($conf->use_javascript_ajax)) {
					print '&nbsp;'.img_picto($langs->trans('Generate'), 'refresh', 'id="generate_token'.$constname.'" class="linkobject"');
					print "
".'<script type="text/javascript">';
					print '$(document).ready(function () {
						$("#generate_token'.$constname.'").click(function() {
							$.get("'.DOL_URL_ROOT.'/core/ajax/security.php", {action: "getrandompassword", generic: true}, function(token) {
								$("#'.$constname.'").val(token);
							});
						});
						$("#reveal'.$constname.'").click(function(e) {
							e.preventDefault();
							var a = $(this), i = $("#'.$constname.'");
							if (a.data("shown")) {
								i.attr("type", "password").val("");
								a.data("shown", false).text(a.data("show"));
								return;
							}
							$.getJSON(a.data("url"), {name: a.data("const"), token: a.data("token")}, function(r) {
								if (r && typeof r.value !== "undefined") {
									i.attr("type", "text").val(r.value);
									a.data("shown", true).text(a.data("hide"));
								} else {
									$.jnotify((r && r.error) ? r.error : "Error", "error");
								}
							});
						});
					});';
					print '</script>';
				}
			} elseif ($val['type'] == 'product') {
				if (!empty($conf->product->enabled) || !empty($conf->service->enabled)) {
					$selected = (empty($conf->global->$constname) ? '' : $conf->global->$constname);
					$form->select_produits($selected, $constname, '', 0);
				}
			} elseif ($val['type'] == 'company') {
				if (true) {
					echo $form->select_company($conf->global->{$constname}, $constname, '', '', 0);
				}
			} elseif ($val['type'] == 'types_paiements') {
				if (true) {
					echo $form->select_types_paiements($conf->global->{$constname}, $constname, '', 0);
				}
			} elseif ($val['type'] == 'comptes') {
				if (true) {
					$form->select_comptes($conf->global->{$constname}, $constname, 0, '', 1);
				}
			} elseif ($val['type'] == 'user') {
				if (true) {
					echo $form->select_dolusers($conf->global->{$constname}, $constname, 1);
				}
			} elseif (false && $val['type'] == 'date') {
				$selected = '';
				$displayhour = 0;
				$displaymin = 0;
				//echo $form->selectDate(implode('/', array_reverse(explode('-', $conf->global->{$constname}))), $constname, $displayhour, $displaymin, 1, 'form'.$constname, 1, 0);
				print '<input name="'.$constname.'" type="text" class="hasDatepicker" value="'.$conf->global->{$constname}.'">';
				//print '<input name="'.$constname.'"  class="flat '.(empty($val['css']) ? 'minwidth200' : $val['css']).'" value="'.$conf->global->{$constname}.'">';
			} elseif ($val['type'] == 'separator') {
				print '';
			} else {
				print '<input name="'.$constname.'"  class="flat '.(empty($val['css']) ? 'minwidth200' : $val['css']).'" value="'.$conf->global->{$constname}.'">';
			}
			print '</td></tr>';
		}
	}
	print '</table>';

	print '<br><div class="center">';
	print '<input class="button button-save" type="submit" value="'.$langs->trans("Save").'">';
	print '</div>';

	print '</form>';
	print '<br>';
} else {
	if (!empty($arrayofparameters)) {
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans("Parameter").'</td><td>'.$langs->trans("Value").'</td></tr>';

		foreach ($arrayofparameters as $constname => $val) {
			if ($val['enabled']==1) {
				$setupnotempty++;
				print '<tr class="oddeven"><td>';
				$tooltiphelp = (($langs->trans($constname . 'Tooltip') != $constname . 'Tooltip') ? $langs->trans($constname . 'Tooltip') : '');
				print ($val['type'] == 'separator' ?'<b>' :'').$form->textwithpicto($langs->trans($constname), $tooltiphelp).($val['type'] == 'separator' ?'</b>' :'');
				print '</td><td>';

				if ($val['type'] == 'textarea') {
					print dol_nl2br($conf->global->{$constname});
				} elseif ($val['type']== 'html') {
					print  $conf->global->{$constname};
				} elseif ($val['type'] == 'yesno') {
					print ajax_constantonoff($constname);
				} elseif ($val['type'] == 'array') {
					if($conf->global->{$constname} && isset($val['list'][$conf->global->{$constname}])) {
						echo $langs->trans($val['list'][$conf->global->{$constname}]);
					}
				} elseif ($val['type'] == 'multiarray') {
					if($conf->global->{$constname}) {
						foreach(explode(',', $conf->global->{$constname}) as $key) {
							echo $langs->trans($val['list'][$key]).'<br />';
						}
					}
				} elseif (preg_match('/emailtemplate:/', $val['type'])) {
					include_once DOL_DOCUMENT_ROOT . '/core/class/html.formmail.class.php';
					$formmail = new FormMail($db);

					$tmp = explode(':', $val['type']);

					$template = $formmail->getEMailTemplate($db, $tmp[1], $user, $langs, $conf->global->{$constname});
					if ($template<0) {
						setEventMessages(null, $formmail->errors, 'errors');
					}
					print $langs->trans($template->label);
				} elseif (preg_match('/category:/', $val['type'])) {
					$c = new Categorie($db);
					$result = $c->fetch($conf->global->{$constname});
					if ($result < 0) {
						setEventMessages(null, $c->errors, 'errors');
					} elseif ($result > 0 ) {
						$ways = $c->print_all_ways(' &gt;&gt; ', 'none', 0, 1); // $ways[0] = "ccc2 >> ccc2a >> ccc2a1" with html formated text
						$toprint = array();
						foreach ($ways as $way) {
							$toprint[] = '<li class="select2-search-choice-dolibarr noborderoncategories"' . ($c->color ? ' style="background: #' . $c->color . ';"' : ' style="background: #bbb"') . '>' . $way . '</li>';
						}
						print '<div class="select2-container-multi-dolibarr" style="width: 90%;"><ul class="select2-choices-dolibarr">' . implode(' ', $toprint) . '</ul></div>';
					}
				} elseif (preg_match('/thirdparty_type/', $val['type'])) {
					if ($conf->global->{$constname}==2) {
						print $langs->trans("Prospect");
					} elseif ($conf->global->{$constname}==3) {
						print $langs->trans("ProspectCustomer");
					} elseif ($conf->global->{$constname}==1) {
						print $langs->trans("Customer");
					} elseif ($conf->global->{$constname}==0) {
						print $langs->trans("NorProspectNorCustomer");
					}
				} elseif ($val['type'] == 'product') {
					$product = new Product($db);
					$resprod = $product->fetch($conf->global->{$constname});
					if ($resprod > 0) {
						print $product->ref;
					} elseif ($resprod < 0) {
						setEventMessages(null, $object->errors, "errors");
					}
				} elseif ($val['type'] == 'securekey') {
					if (!empty($conf->global->{$constname})) {
						$strlen = strlen($conf->global->{$constname});
						$straff = $strlen>=10 ?2 :($strlen>=5 ?1 :0);
						print ($straff ?substr($conf->global->{$constname}, 0, 1) :'')
							.str_repeat('*', $strlen-$straff )
							.($straff>=2 ?substr($conf->global->{$constname}, -1, 1) :'');
					}
					else {
						echo '';
					}
				} else {
					print $conf->global->{$constname};
				}
				print '</td></tr>';
			}
		}

		print '</table>';

		print '<div class="tabsAction">';
		print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=edit'.$mmisetuptabparam.'">'.$langs->trans("Modify").'</a>';
		print '</div>';
	} else {
		print '<br>'.$langs->trans("NothingToSetup");
	}
}

$myTmpObjects = array();
$myTmpObjects['MyObject'] = array('includerefgeneration'=>0, 'includedocgeneration'=>0);


foreach ($myTmpObjects as $myTmpObjectKey => $myTmpObjectArray) {
	if ($myTmpObjectKey == 'MyObject') {
		continue;
	}
	if ($myTmpObjectArray['includerefgeneration']) {
		/*
		 * Orders Numbering model
		 */
		$setupnotempty++;

		print load_fiche_titre($langs->trans("NumberingModules", $myTmpObjectKey), '', '');

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>'.$langs->trans("Name").'</td>';
		print '<td>'.$langs->trans("Description").'</td>';
		print '<td class="nowrap">'.$langs->trans("Example").'</td>';
		print '<td class="center" width="60">'.$langs->trans("Status").'</td>';
		print '<td class="center" width="16">'.$langs->trans("ShortInfo").'</td>';
		print '</tr>'."\n";

		clearstatcache();

		foreach ($dirmodels as $reldir) {
			$dir = dol_buildpath($reldir."core/modules/".$moduledir);

			if (is_dir($dir)) {
				$handle = opendir($dir);
				if (is_resource($handle)) {
					while (($file = readdir($handle)) !== false) {
						if (strpos($file, 'mod_'.strtolower($myTmpObjectKey).'_') === 0 && substr($file, dol_strlen($file) - 3, 3) == 'php') {
							$file = substr($file, 0, dol_strlen($file) - 4);

							require_once $dir.'/'.$file.'.php';

							$module = new $file($db);

							// Show modules according to features level
							if ($module->version == 'development' && $conf->global->MAIN_FEATURES_LEVEL < 2) {
								continue;
							}
							if ($module->version == 'experimental' && $conf->global->MAIN_FEATURES_LEVEL < 1) {
								continue;
							}

							if ($module->isEnabled()) {
								dol_include_once('/'.$moduledir.'/class/'.strtolower($myTmpObjectKey).'.class.php');

								print '<tr class="oddeven"><td>'.$module->name."</td><td>\n";
								print $module->info();
								print '</td>';

								// Show example of numbering model
								print '<td class="nowrap">';
								$tmp = $module->getExample();
								if (preg_match('/^Error/', $tmp)) {
									$langs->load("errors");
									print '<div class="error">'.$langs->trans($tmp).'</div>';
								} elseif ($tmp == 'NotConfigured') {
									print $langs->trans($tmp);
								} else {
									print $tmp;
								}
								print '</td>'."\n";

								print '<td class="center">';
								$constforvar = $moduleprefix.'_'.strtoupper($myTmpObjectKey).'_ADDON';
								if ($conf->global->$constforvar == $file) {
									print img_picto($langs->trans("Activated"), 'switch_on');
								} else {
									print '<a href="'.$_SERVER["PHP_SELF"].'?action=setmod&token='.newToken().'&object='.strtolower($myTmpObjectKey).'&value='.urlencode($file).'">';
									print img_picto($langs->trans("Disabled"), 'switch_off');
									print '</a>';
								}
								print '</td>';

								$mytmpinstance = new $myTmpObjectKey($db);
								$mytmpinstance->initAsSpecimen();

								// Info
								$htmltooltip = '';
								$htmltooltip .= ''.$langs->trans("Version").': <b>'.$module->getVersion().'</b><br>';

								$nextval = $module->getNextValue($mytmpinstance);
								if ("$nextval" != $langs->trans("NotAvailable")) {  // Keep " on nextval
									$htmltooltip .= ''.$langs->trans("NextValue").': ';
									if ($nextval) {
										if (preg_match('/^Error/', $nextval) || $nextval == 'NotConfigured') {
											$nextval = $langs->trans($nextval);
										}
										$htmltooltip .= $nextval.'<br>';
									} else {
										$htmltooltip .= $langs->trans($module->error).'<br>';
									}
								}

								print '<td class="center">';
								print $form->textwithpicto('', $htmltooltip, 1, 0);
								print '</td>';

								print "</tr>\n";
							}
						}
					}
					closedir($handle);
				}
			}
		}
		print "</table><br>\n";
	}

	if ($myTmpObjectArray['includedocgeneration']) {
		/*
		 * Document templates generators
		 */
		$setupnotempty++;
		$type = strtolower($myTmpObjectKey);

		print load_fiche_titre($langs->trans("DocumentModules", $myTmpObjectKey), '', '');

		// Load array def with activated templates
		$def = array();
		$sql = "SELECT nom";
		$sql .= " FROM ".MAIN_DB_PREFIX."document_model";
		$sql .= " WHERE type = '".$db->escape($type)."'";
		$sql .= " AND entity = ".$conf->entity;
		$resql = $db->query($sql);
		if ($resql) {
			$i = 0;
			$num_rows = $db->num_rows($resql);
			while ($i < $num_rows) {
				$array = $db->fetch_array($resql);
				array_push($def, $array[0]);
				$i++;
			}
		} else {
			dol_print_error($db);
		}

		print "<table class=\"noborder\" width=\"100%\">\n";
		print "<tr class=\"liste_titre\">\n";
		print '<td>'.$langs->trans("Name").'</td>';
		print '<td>'.$langs->trans("Description").'</td>';
		print '<td class="center" width="60">'.$langs->trans("Status")."</td>\n";
		print '<td class="center" width="60">'.$langs->trans("Default")."</td>\n";
		print '<td class="center" width="38">'.$langs->trans("ShortInfo").'</td>';
		print '<td class="center" width="38">'.$langs->trans("Preview").'</td>';
		print "</tr>\n";

		clearstatcache();

		foreach ($dirmodels as $reldir) {
			foreach (array('', '/doc') as $valdir) {
				$realpath = $reldir."core/modules/".$moduledir.$valdir;
				$dir = dol_buildpath($realpath);

				if (is_dir($dir)) {
					$handle = opendir($dir);
					if (is_resource($handle)) {
						while (($file = readdir($handle)) !== false) {
							$filelist[] = $file;
						}
						closedir($handle);
						arsort($filelist);

						foreach ($filelist as $file) {
							if (preg_match('/\.modules\.php$/i', $file) && preg_match('/^(pdf_|doc_)/', $file)) {
								if (file_exists($dir.'/'.$file)) {
									$name = substr($file, 4, dol_strlen($file) - 16);
									$classname = substr($file, 0, dol_strlen($file) - 12);

									require_once $dir.'/'.$file;
									$module = new $classname($db);

									$modulequalified = 1;
									if ($module->version == 'development' && $conf->global->MAIN_FEATURES_LEVEL < 2) {
										$modulequalified = 0;
									}
									if ($module->version == 'experimental' && $conf->global->MAIN_FEATURES_LEVEL < 1) {
										$modulequalified = 0;
									}

									if ($modulequalified) {
										print '<tr class="oddeven"><td width="100">';
										print (empty($module->name) ? $name : $module->name);
										print "</td><td>\n";
										if (method_exists($module, 'info')) {
											print $module->info($langs);
										} else {
											print $module->description;
										}
										print '</td>';

										// Active
										if (in_array($name, $def)) {
											print '<td class="center">'."\n";
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=del&amp;token='.newToken().'&amp;value='.$name.'">';
											print img_picto($langs->trans("Enabled"), 'switch_on');
											print '</a>';
											print '</td>';
										} else {
											print '<td class="center">'."\n";
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=set&amp;token='.newToken().'&amp;value='.$name.'&amp;scan_dir='.urlencode($module->scandir).'&amp;label='.urlencode($module->name).'">'.img_picto($langs->trans("Disabled"), 'switch_off').'</a>';
											print "</td>";
										}

										// Default
										print '<td class="center">';
										$constforvar = $moduleprefix.'_'.strtoupper($myTmpObjectKey).'_ADDON';
										if ($conf->global->$constforvar == $name) {
											//print img_picto($langs->trans("Default"), 'on');
											// Even if choice is the default value, we allow to disable it. Replace this with previous line if you need to disable unset
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=unsetdoc&amp;token='.newToken().'&amp;object='.urlencode(strtolower($myTmpObjectKey)).'&amp;value='.$name.'&amp;scan_dir='.$module->scandir.'&amp;label='.urlencode($module->name).'&amp;type='.urlencode($type).'" alt="'.$langs->trans("Disable").'">'.img_picto($langs->trans("Enabled"), 'on').'</a>';
										} else {
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=setdoc&amp;token='.newToken().'&amp;object='.urlencode(strtolower($myTmpObjectKey)).'&amp;value='.$name.'&amp;scan_dir='.urlencode($module->scandir).'&amp;label='.urlencode($module->name).'" alt="'.$langs->trans("Default").'">'.img_picto($langs->trans("Disabled"), 'off').'</a>';
										}
										print '</td>';

										// Info
										$htmltooltip = ''.$langs->trans("Name").': '.$module->name;
										$htmltooltip .= '<br>'.$langs->trans("Type").': '.($module->type ? $module->type : $langs->trans("Unknown"));
										if ($module->type == 'pdf') {
											$htmltooltip .= '<br>'.$langs->trans("Width").'/'.$langs->trans("Height").': '.$module->page_largeur.'/'.$module->page_hauteur;
										}
										$htmltooltip .= '<br>'.$langs->trans("Path").': '.preg_replace('/^\//', '', $realpath).'/'.$file;

										$htmltooltip .= '<br><br><u>'.$langs->trans("FeaturesSupported").':</u>';
										$htmltooltip .= '<br>'.$langs->trans("Logo").': '.yn($module->option_logo, 1, 1);
										$htmltooltip .= '<br>'.$langs->trans("MultiLanguage").': '.yn($module->option_multilang, 1, 1);

										print '<td class="center">';
										print $form->textwithpicto('', $htmltooltip, 1, 0);
										print '</td>';

										// Preview
										print '<td class="center">';
										if ($module->type == 'pdf') {
											print '<a href="'.$_SERVER["PHP_SELF"].'?action=specimen&module='.$name.'&object='.$myTmpObjectKey.'">'.img_object($langs->trans("Preview"), 'pdf').'</a>';
										} else {
											print img_object($langs->trans("PreviewNotAvailable"), 'generic');
										}
										print '</td>';

										print "</tr>\n";
									}
								}
							}
						}
					}
				}
			}
		}

		print '</table>';
	}
}

if (empty($setupnotempty)) {
	print '<br>'.$langs->trans("NothingToSetup");
}

// Page end
print dol_get_fiche_end();

llxFooter();
$db->close();
