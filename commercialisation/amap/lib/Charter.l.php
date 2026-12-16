<?php
namespace amap;

/**
 * Le PDF joint à la charte d'une AMAP (`Configuration.charterFile`), à télécharger sous le texte de sa
 * page publique. Le fichier est écrit tel qu'il a été déposé, et le champ de la configuration porte son
 * hash.
 */
class CharterLib extends \media\MediaLib {

	protected $type = 'amap-charter';

}
?>
