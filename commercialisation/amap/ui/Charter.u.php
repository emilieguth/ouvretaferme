<?php
namespace amap;

/**
 * Sert à retrouver le fichier d'un hash (`getBasenameByHash()`) : le PDF se télécharge par la page de
 * la charte, sous un nom qui dit ce qu'il est, et non par l'adresse du stockage.
 */
class CharterUi extends \media\MediaUi {

	protected $type = 'amap-charter';

}
?>
