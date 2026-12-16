<?php
/**
 * Rattache les produits des structures qui vendent sans avoir jamais saisi de prix.
 *
 * Premier de la chaîne, une heure avant `catalog` : les rattachements posés cette
 * nuit doivent recevoir leur tarif puis entrer dans l'arrêté de la même nuit.
 *
 * Le lot se rejoue tant que la structure n'a pas répondu, et ne peut que compléter :
 * un produit déjà tranché — accepté, suggéré ou refusé — reste hors de sa portée.
 * Une fois le premier prix saisi, la structure en sort d'elle-même.
 */
new Page()
	->cron('index', function($data) {

		$stats = \quotation\QuotationLib::attachByTurnover();

		echo $stats['accepted']." produits rattachés sur ".$stats['structures']." structures, "
			.$stats['unmatched']." produits non reconnus, "
			.$stats['skipped']." structures écartées faute de production cotée\n";

	}, interval: '20 1 * * *');
?>
