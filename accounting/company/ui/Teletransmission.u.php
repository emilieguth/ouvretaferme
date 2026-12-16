<?php
namespace company;

/**
 * Le rendu de la télétransmission aux impôts, que son répondant déclare en répondant à `getTeletransmissionUi` par
 * un observateur `ui/Company.o.php`, une closure par opération de OPERATIONS. Sans répondant, aucun lien n'est
 * donné et aucun message n'est écrit.
 *
 * Le registre est global pour la même raison que celui de TeletransmissionLib.
 */
class TeletransmissionUi {

	use \Notifiable;

	const OPERATIONS = [
		'getDeclarationFailed',
		'urlVatSend',
		'urlTaxReturnSend',
	];

	private static ?array $teletransmission = NULL;

	/**
	 * @return array<string, \Closure> vide sans répondant
	 */
	public static function getTeletransmission(): array {

		return self::$teletransmission ??= self::check(self::notify('getTeletransmissionUi'));

	}

	/**
	 * Mêmes refus que TeletransmissionLib::check(), sur OPERATIONS de cette classe.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one teletransmission can be declared, '.count($declarations).' are');
		}

		$teletransmission = first($declarations);

		foreach($teletransmission as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Teletransmission operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Teletransmission operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $teletransmission) === FALSE) {
				throw new \Exception('Teletransmission operation \''.$operation.'\' is missing');
			}

		}

		return $teletransmission;

	}

	/**
	 * Ce qu'un envoi en échec n'a pas encore déposé, d'après `transmissionFailedType`
	 * (`TeletransmissionLib::fillDeclarationTimeline()`).
	 */
	public function getDeclarationFailed(\vat\Declaration $eDeclaration): string {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? '' : $teletransmission['getDeclarationFailed']($eDeclaration);

	}

	/**
	 * La page d'envoi de la déclaration, NULL sans répondant.
	 */
	public static function urlVatSend(\structure\Structure $eStructure, \vat\Declaration $eDeclaration): ?string {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? NULL : $teletransmission['urlVatSend']($eStructure, $eDeclaration);

	}

	/**
	 * La page d'envoi de la liasse de l'exercice, NULL sans répondant.
	 */
	public static function urlTaxReturnSend(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): ?string {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? NULL : $teletransmission['urlTaxReturnSend']($eStructure, $eFinancialYear);

	}

}
?>
