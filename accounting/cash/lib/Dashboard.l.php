<?php
namespace cash;

/**
 * Ce que les cahiers de caisse apportent à l'accueil d'une structure : chaque cahier actif, son solde,
 * la date de sa dernière clôture et s'il est en retard.
 *
 * Un bloc, `heavy` : les cahiers vivent dans la base de la structure, que `/` ne branche
 * pas. Le contrat de la paire est écrit dans `base/dashboard/CLAUDE.md` et tenu par
 * `base/dashboard/test/DashboardBlockSentinel.t.php`.
 */
class DashboardLib {

	/**
	 * Le cache est court parce que personne ne l'efface : une clôture faite reste annoncée à faire sur
	 * l'accueil jusqu'à son expiration (`base/dashboard/CLAUDE.md`, « Ce qui n'est pas encore écrit »).
	 */
	const int CACHE = 300;

	/**
	 * Pas de `max` : une structure tient quelques cahiers, un par moyen de paiement encaissé, et la
	 * carte les montre tous, comme l'écran des cahiers.
	 */
	public static function getBlocks(): array {

		return [
			'cash-registers' => [
				'section' => 'accounting',
				'feature' => 'hasAccounting',
				'right' => 'canObserveAccounting',
				// Proposé dans le réglage, sans paraître chez qui ne l'a pas choisi (décidé le 2026-11-03).
				'default' => FALSE,
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::CACHE
			]
		];

	}

	public static function getContributions(): array {
		return [];
	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'cash-registers' => self::getRegisters($eStructure)
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'cash-registers' => \structure\StructureUi::urlCash(eStructure: $eStructure)
		};

	}

	/**
	 * Les cahiers actifs, ceux qui ont des opérations à clôturer devant, puis dans l'ordre de l'écran
	 * des cahiers, qui les range par numéro.
	 *
	 * `RegisterLib::getList()` est la requête de cet écran et porte déjà le compte du brouillard par
	 * cahier : elle rend aussi les cahiers désactivés, qu'un accueil ne montre pas (arbitrage du cadrage
	 * L4, question 4), ni un cahier à zéro sans rien à clôturer (L152), et sans cahier à montrer le
	 * bloc disparaît. Sans abonnement à la comptabilité aussi,
	 * comme l'écran des cahiers renvoie vers l'abonnement (question 6).
	 *
	 * La base de la structure se branche ici : la route du bloc ne branche aucune base.
	 */
	private static function getRegisters(\structure\Structure $eStructure): ?array {

		if($eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE) {
			return NULL;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$ccRegister = RegisterLib::getList();

		if($ccRegister->offsetExists(Register::ACTIVE) === FALSE) {
			return NULL;
		}

		$registers = [];

		foreach($ccRegister[Register::ACTIVE] as $eRegister) {

			// Jamais de ligne à zéro : un cahier sans solde ni opération à clôturer n'a rien à dire
			if($eRegister['balance'] === 0.0 and $eRegister['operationsDraft'] === 0) {
				continue;
			}

			$registers[] = [
				'color' => $eRegister['color'],
				'method' => implode(' + ', RegisterUi::getMethodNames($eRegister, RegisterMethodLib::getMethodsByRegister($eRegister))),
				'balance' => $eRegister['balance'],
				'closedAt' => $eRegister['closedAt'],
				'operationsDraft' => $eRegister['operationsDraft'],
				'late' => self::isLate($eRegister['closedAt'], $eRegister['operationsDraft'])
			];

		}

		if($registers === []) {
			return NULL;
		}

		// `usort()` est stable : à l'intérieur de chaque groupe, l'ordre de l'écran des cahiers tient.
		usort($registers, fn(array $registerLeft, array $registerRight) => ($registerRight['operationsDraft'] > 0) <=> ($registerLeft['operationsDraft'] > 0));

		return [
			'registers' => $registers
		];

	}

	/**
	 * Un cahier est en retard quand le mois qui suit sa dernière clôture est fini depuis plus d'un mois
	 * (L130, décidé le 2026-10-31) : clôturé au 31 août, il l'est à partir du 31 octobre. Un cahier
	 * jamais clôturé l'est dès qu'il a une opération, et un cahier sans opération dans le brouillard
	 * n'a rien à clôturer, quelle que soit sa dernière clôture.
	 */
	private static function isLate(?string $closedAt, int $operationsDraft): bool {

		if($operationsDraft === 0) {
			return FALSE;
		}

		if($closedAt === NULL) {
			return TRUE;
		}

		$monthEnd = date('Y-m-d', strtotime('last day of next month', strtotime($closedAt)));

		return (date('Y-m-d', strtotime($monthEnd.' + 1 month')) < \Clock::date());

	}

}
?>
