<?php
/**
 * Chaque nuit, vide la corbeille des justificatifs (CL-56), efface les fichiers dont la conservation
 * est passée (D2, CL-44) et rattrape les lectures que la file ne reprendra plus seule.
 */
new Page()
	->cron('index', function($data) {

		$cStructure = \structure\Structure::model()
			->select(['id', 'version', 'type', 'producerType', 'membership'])
			->whereId('IN', \company\CompanyLib::getAccountingStructures())
			->getCollection();

		\proof\ProofLib::cleanStructures($cStructure, function(\structure\Structure $eStructure) {
			\proof\ProofLib::purgeTrash();
			\proof\ProofLib::eraseExpired($eStructure);
			\proof\ReadLib::rescue($eStructure);
		});

	}, interval: '40 4 * * *');
?>
