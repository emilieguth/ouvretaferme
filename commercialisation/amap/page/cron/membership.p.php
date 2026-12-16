<?php
new Page()
	->cron('expire', function($data) {

		\amap\MembershipLib::expire();

		// Dans le même passage de minuit : une demande non confirmée expire comme une adhésion, et une
		// ligne de crontab de plus ne servirait qu'à la même heure.
		\amap\MembershipRequestLib::purgeUnconfirmed();

		// Dans une AMAP fermée, le producteur qui a livré son dernier panier la quitte le lendemain, et
		// l'AMAP est finie quand le dernier l'a fait, le même jour qu'une adhésion qui n'a plus de quoi
		// servir : la même passe, pour la même raison.
		\amap\CloseLib::archiveIdleAll();
		\amap\CloseLib::finishAll();

	}, interval: '0 0 * * *')
	->cron('remind', function($data) {

		\amap\MembershipLib::remind();

	}, interval: '0 8 * * *');
?>
