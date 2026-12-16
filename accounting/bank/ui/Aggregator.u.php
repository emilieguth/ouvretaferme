<?php
namespace bank;

/**
 * Le rendu du service bancaire, que son package déclare en répondant à `getAggregatorUi` par un
 * observateur `ui/Bank.o.php`, une closure par opération de OPERATIONS. Sans service, aucun formulaire
 * n'est rendu et aucun lien n'est donné.
 *
 * Le registre est global pour la même raison que celui de AggregatorLib.
 */
class AggregatorUi {

	use \Notifiable;

	const OPERATIONS = [
		'connectForm',
		'changeForm',
		'queryAspsp',
		'url',
	];

	// Les gestes sur la connexion d'un compte dont url() donne l'adresse
	const REFRESH = 'refresh';
	const RECONNECT = 'reconnect';

	private static ?array $aggregator = NULL;

	/**
	 * @return array<string, \Closure> vide sans service
	 */
	public static function getAggregator(): array {

		return self::$aggregator ??= self::check(self::notify('getAggregatorUi'));

	}

	/**
	 * Mêmes refus que AggregatorLib::check(), sur OPERATIONS de cette classe.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one bank aggregator can be declared, '.count($declarations).' are');
		}

		$aggregator = first($declarations);

		foreach($aggregator as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $aggregator) === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is missing');
			}

		}

		return $aggregator;

	}

	/**
	 * Le formulaire qui connecte le compte à sa banque, ou en renouvelle la connexion.
	 */
	public function connectForm(\structure\Structure $eStructure, BankAccount $eBankAccount): string {

		$aggregator = self::getAggregator();

		return $aggregator === [] ? '' : $aggregator['connectForm']($eStructure, $eBankAccount);

	}

	/**
	 * Le formulaire d'un compte connecté, qui en change la banque ou en révoque l'accès.
	 */
	public function changeForm(\structure\Structure $eStructure, BankAccount $eBankAccount): string {

		$aggregator = self::getAggregator();

		return $aggregator === [] ? '' : $aggregator['changeForm']($eStructure, $eBankAccount);

	}

	/**
	 * Le champ de recherche d'une banque parmi celles que le service relie.
	 */
	public function queryAspsp(\PropertyDescriber $d, \structure\Structure $eStructure): void {

		$aggregator = self::getAggregator();

		if($aggregator !== []) {
			$aggregator['queryAspsp']($d, $eStructure);
		}

	}

	/**
	 * L'adresse d'un geste sur la connexion d'un compte, REFRESH ou RECONNECT, NULL sans service.
	 */
	public static function url(\structure\Structure $eStructure, string $action): ?string {

		$aggregator = self::getAggregator();

		return $aggregator === [] ? NULL : $aggregator['url']($eStructure, $action);

	}

}
?>
