<?php
/**
 * Où mènent, sur la démo, les liens vers les hôtes qu'elle ne sert pas (boutiques, sites, réseaux, API). L'adresse
 * est fixe et la page ne lit rien de ce qui la suit : ce que le lien d'origine portait ne s'affiche ni ne se rejoue.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->get('/hors-demo', fn($data) => throw new ViewAction($data));
?>
