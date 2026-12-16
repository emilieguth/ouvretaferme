<?php
/**
 * Arrête les relevés de prix du jour.
 *
 * Deux écritures en une passe : le détail par structure dans ReferenceDaily, puis
 * l'agrégat dans Reference. Le détail de plus de `ReferenceLib::DAILY_RETENTION` jours est
 * effacé dans la foulée — c'est Reference qui porte la mémoire, elle est agrégée.
 *
 * Le jour arrêté est J-REFERENCE_DELAY et non le jour même : une saisie fautive
 * du matin a ainsi le temps d'être corrigée avant d'être figée.
 *
 * Une heure pleine sépare cette passe de celles qui l'alimentent — catalog à
 * 2h20, tracking à 3h20 : leur ordre est une contrainte, et les dix minutes
 * qu'ils avaient ne laissaient aucune marge un jour de charge.
 */
new Page()
	->cron('index', function($data) {

		\quotation\ReferenceLib::computeDay(\quotation\ReferenceLib::getCurrentDate());

	}, interval: '20 4 * * *');
?>
