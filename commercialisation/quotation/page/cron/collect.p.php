<?php
/**
 * Fige les prix et les chiffres des collectes terminées dont l'arrêté de la dernière date est
 * écrit (`CollectLib::freezeCollect()`) : qui a répondu, sur combien.
 *
 * La population d'un réseau change (fermes rattachées ou sorties, invitations, réponses
 * supprimées) et `ResponseLib::delete()` efface les prix d'une réponse : ces chiffres ne se
 * recalculent pas plus tard.
 *
 * L'arrêté d'une date s'écrit à 04 h 20 deux jours après elle : une collecte finie un jour J se
 * fige à 00 h 05 à J+3. Ses fermes membres et leurs réponses sont arrêtées avant, à la clôture
 * ou par la première nuit qui suit sa date de fin (`CollectLib::arrest()`), donc figer plus tard
 * lit la population de sa fin. Chaque collecte se fige à part (`CollectLib::freeze()`).
 */
new Page()
	->cron('index', function($data) {

		\quotation\CollectLib::freeze();

	}, interval: '5 0 * * *');
?>
