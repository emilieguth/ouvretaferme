<?php
/**
 * Aligne toutes les heures le registre des justificatifs sur les bases des structures (R-144), lu par
 * /company/admin/proofRegister, et retire du journal des e-mails reçus (/company/admin/proofEmail) les lignes
 * de plus de trois mois.
 *
 * À la minute 35, loin de l'heure pile et de la passe des structures comptables, à la minute 5. Une
 * heure ratée se rattrape à la suivante : la passe relit tout.
 */
new Page()
	->cron('index', function($data) {

		$failed = \company\ProofRegisterLib::compute();

		if($failed > 0) {
			echo 'Bases de structure non lues : '.$failed."\n";
		}

		\company\ProofEmailHistoryLib::clean();

	}, interval: '35 * * * *');
?>
