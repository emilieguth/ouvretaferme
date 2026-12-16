<?php
namespace company;

class CompanySetting extends \Settings {

	const DEFAULT_PLAN = Plan::AGRICULTURAL;

	const PCA_LINK = 'https://www.anc.gouv.fr/files/anc/files/1_Normes_fran%C3%A7aises/Reglements/2020/Reglt_2020_04/Reglt_2020_04_comptes-annuels-exploitations-agricoles.pdf';
	const PCG_LINK = 'https://www.anc.gouv.fr/files/anc/files/1_Normes_fran%C3%A7aises/Plans%20comptables/PCG--1er-janvier-2025.pdf';

	/**
	 * La réinitialisation de la comptabilité est ouverte à toutes les structures. La constante garde la
	 * carte des paramètres et les trois routes de `company/configuration` : la repasser à FALSE referme
	 * le geste partout sans toucher à son code.
	 */
	const RESET_IS_ACTIVE = TRUE;

	/**
	 * Les taux de référence de la BCE : le jour publié, les 90 derniers jours pour rattraper un passage
	 * manqué, et tout l'historique depuis 1999 pour le script qui remplit la table une fois.
	 */
	const EXCHANGE_RATE_DAILY_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
	const EXCHANGE_RATE_RECENT_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
	const EXCHANGE_RATE_HISTORY_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

	// En secondes. L'historique pèse 8 Mo et se lit une fois, depuis la ligne de commande.
	const EXCHANGE_RATE_TIMEOUT = 30;
	const EXCHANGE_RATE_HISTORY_TIMEOUT = 300;

	// En octets. La réponse se garde en mémoire avant d'être lue : la borne empêche un corps démesuré de
	// la remplir, très au-dessus de l'historique complet (8 Mo, environ 300 Ko de plus par an)
	const EXCHANGE_RATE_MAX_SIZE = 64 * 1024 * 1024;

	/**
	 * En jours. Le taux d'un jour sans publication est celui du dernier jour publié : week-end, jours
	 * fériés TARGET, jusqu'à quatre jours à Pâques. Au-delà, le taux trouvé n'est plus celui du jour,
	 * et rien n'est proposé.
	 */
	const EXCHANGE_RATE_DELAY = 7;

	// Publiée chaque jour ouvré depuis 1999 : c'est sur elle qu'on lit le dernier jour enregistré.
	const EXCHANGE_RATE_REFERENCE_CURRENCY = 'USD';

	public static function isInvoicingActive(\structure\Structure $eStructure): bool {

		return $eStructure->acceptInvoicing();

	}

	public static function isAccountingAvailable(\structure\Structure $eStructure): bool {

		return (
			$eStructure->isInstalled() or
			$eStructure->producerType() === \structure\Structure::TRAINING or
			($eStructure->producerType() === \structure\Structure::TEST and \structure\StructureSetting::$testAccountingOpen)
		);

	}

	/**
	 * Les structures dont l'import des achats propose le compte par la nature de l'article. Les autres
	 * choisissent chaque compte elles-mêmes, dans le panneau de l'autocomplétion. En dev, F8 s'y ajoute
	 * pour le décor des tests de l'écran.
	 */
	#[\ClosedSource]
	const NATURE_STRUCTURE_BETA_PROD = [];

	const NATURE_STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? [\structure\FixtureLib::F8, ...self::NATURE_STRUCTURE_BETA_PROD] : self::NATURE_STRUCTURE_BETA_PROD;

	public static function isNatureActive(\structure\Structure $eStructure): bool {

		return in_array($eStructure['id'], self::NATURE_STRUCTURE_BETA);

	}

}
?>
