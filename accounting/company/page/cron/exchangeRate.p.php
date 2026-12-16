<?php
/**
 * Les taux de référence de la BCE, chaque jour ouvré après leur publication, vers 16 h. Le passage
 * rattrape les 90 derniers jours quand un jour ouvré manque (`ExchangeRateLib::synchronize()`).
 *
 * Il ne dit rien quand tout s'est écrit. Un flux qui ne répond pas ou ne se lit pas, une ligne refusée
 * ou un taux reçu qui diffère de celui de la base partent sur le salon de l'équipe : sans eux, un
 * justificatif en devise ne propose plus son écriture, ou la propose sur un taux que la BCE n'a pas
 * publié.
 *
 * À la minute 50, hors des passes horaires des registres et du dictionnaire (5, 20, 30, 35 et 45).
 */
new Page()
	->cron('index', function($data) {

		$report = \company\ExchangeRateLib::synchronize();

		if(\company\ExchangeRateLib::isReportClean($report)) {
			return;
		}

		$lines = [];

		foreach($report['failed'] as $url => $failed) {
			$lines[] = match($failed) {
				\company\ExchangeRateLib::FAILED_HTTP => 'Pas de réponse 200 de '.$url,
				\company\ExchangeRateLib::FAILED_READ => 'Flux illisible ou sans jour publié, '.$url,
			};
		}

		foreach($report['conflicts'] as $conflict) {
			$lines[] = 'Taux reçu différent de celui enregistré, '.$conflict['currency'].' du '.$conflict['date'].' ('.$conflict['stored'].' en base, '.$conflict['rate'].' reçu), non réécrit';
		}

		// Une ligne refusée porte ce que le flux a envoyé, que build() n'a pas admis : chaque valeur se
		// coupe à la longueur d'une valeur légitime, pour qu'un flux détourné ne pose pas de texte au salon.
		foreach($report['refused'] as $refused) {
			$lines[] = 'Ligne refusée ('.$refused['fail'].'), devise '.mb_substr($refused['currency'], 0, 3).', jour '.mb_substr($refused['date'], 0, 10).', taux '.mb_substr($refused['rate'], 0, 16);
		}

		\communication\TeamChannelLib::send(
			'💱 **Taux de change de la BCE**',
			[[
				'title' => $report['created'].' taux enregistrés, '.$report['existing'].' déjà en base',
				'description' => mb_substr(implode("\n", $lines), 0, \communication\TeamChannelLib::DESCRIPTION_LENGTH),
				'color' => 15105570,
			]]
		);

	}, interval: '50 16 * * 1-5');
?>
