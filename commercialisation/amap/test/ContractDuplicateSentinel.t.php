<?php
namespace amap;

/**
 * `ContractLib::duplicate()` copie un contrat à partir de `getPropertiesUpdate()`, et non d'une
 * liste écrite chez elle : ce que les réglages savent écrire est ce que la copie reprend, et une
 * propriété qui rejoint les réglages est copiée sans qu'on y revienne.
 *
 * Restent celles qui n'y sont pas. Chacune est ou bien posée par la copie elle-même, ou bien
 * volontairement laissée à l'original, et rien dans le code ne dit laquelle : une colonne ajoutée
 * demain au schéma sans rejoindre les réglages serait perdue en silence, et personne n'aurait de
 * raison d'ouvrir `duplicate()`. D'où cette sentinelle, qui déclare chaque propriété hors réglages
 * avec ce que la duplication en fait.
 *
 * Elle compare dans les deux sens : la propriété apparue sans déclaration, et la déclaration
 * devenue fausse parce que la propriété a disparu ou qu'elle a rejoint `getPropertiesUpdate()`.
 *
 * Lancement : dev/test package=amap file=ContractDuplicateSentinel
 */
class ContractDuplicateSentinelTest extends \Test {

	/**
	 * Les propriétés de `Contract` absentes de `getPropertiesUpdate()`, et ce que la copie en fait.
	 *
	 * TRUE = posée par `duplicate()` elle-même, la valeur de l'original ne convenant pas.
	 * FALSE = laissée à l'original, la copie n'ayant pas à la reprendre.
	 */
	const OUTSIDE_UPDATE = [
		'id' => [FALSE, 'la copie est une autre ligne'],
		'producer' => [TRUE, 'le rattachement est le seul que la copie partage avec sa source'],
		'status' => [TRUE, 'une copie naît en brouillon, quel que soit l\'état de sa source'],
		'source' => [TRUE, 'la copie est préparée par qui duplique, dont le côté n\'est pas forcément celui de l\'auteur de l\'original'],
		'duplicatedFrom' => [TRUE, 'la copie désigne son original, posé par duplicate()'],
		'continuationEmailedAt' => [FALSE, 'un envoi appartient à l\'original ; la copie n\'a rien envoyé'],
		'createdAt' => [FALSE, 'le schéma la pose à l\'insertion'],
		'createdBy' => [FALSE, 'le schéma la pose à l\'insertion'],
		'publishedAt' => [FALSE, 'une copie naît en brouillon, que personne n\'a encore publié'],
		'publishedBy' => [FALSE, 'une copie naît en brouillon, que personne n\'a encore publié'],
		'distributionsMax' => [FALSE, 'plus lue depuis que la saison de paniers se règle en absences, la colonne partant au push suivant'],
	];

	/**
	 * Les propriétés copiées qui portent des dates sans être de type date, et que la copie doit donc
	 * déplacer aussi. Celles de type `date` ou `datetime` se lisent sur le modèle.
	 */
	const DATES_IN_JSON = [
		'paymentDates' => 'les échéances, une liste de jours',
	];

	/**
	 * Les listes copiées qui ne sont pas des dates, et ce que la copie en fait : une liste neuve du
	 * réglage, qui dépendrait de ce que la copie change, serait copiée telle quelle sans déclaration.
	 *
	 * TRUE = bornée par `duplicate()` à ce que la copie porte.
	 * FALSE = copiée telle quelle.
	 */
	const LISTS_IN_JSON = [
		'paymentMethods' => [FALSE, 'les moyens acceptés ne dépendent pas de la période'],
		'paymentCounts' => [TRUE, 'les nombres de règlements, bornés aux dates de la copie (getPaymentCountsBounded())'],
	];

	/**
	 * La copie pose toutes les dates qu'elle reprend sur sa période (`getDatesMoved()`) : une colonne
	 * datée qui rejoint les réglages serait copiée telle quelle, sur la période de l'original, sans que
	 * personne ouvre cette méthode.
	 */
	public function testTheCopyMovesEveryCopiedDate(): void {

		$dated = array_keys(self::DATES_IN_JSON);

		foreach(ContractLib::getPropertiesUpdate() as $property) {

			if(in_array(Contract::model()->getPropertyType($property), ['date', 'datetime'], TRUE)) {
				$dated[] = $property;
			}

		}

		$eContract = new Contract([
			'startAt' => '2026-09-03',
			'endAt' => '2027-06-24',
			'subscriptionEndAt' => '2026-09-01',
			'paymentDates' => ['2026-09-03', '2027-01-07']
		]);

		foreach([
			'getDatesMoved()' => ContractLib::getDatesMoved($eContract, '2027-09-02', '2028-06-22', new \Collection())
		] as $method => $eContractNext) {

			$shifted = array_keys($eContractNext->getArrayCopy());

			$missing = array_diff($dated, $shifted);
			$stale = array_diff($shifted, $dated);

			$this->assertEquals([], array_values($missing), 'propriétés datées que la duplication copie et que '.$method.' ne pose pas, donc copiées sur la période de l\'original : '.implode(', ', $missing));
			$this->assertEquals([], array_values($stale), 'propriétés que '.$method.' pose sans être datées ni déclarées dans DATES_IN_JSON, à déclarer si elles portent des dates : '.implode(', ', $stale));

		}

		$notCopied = array_diff(array_keys(self::DATES_IN_JSON), ContractLib::getPropertiesUpdate());

		$this->assertEquals([], array_values($notCopied), 'propriétés déclarées dans DATES_IN_JSON que la duplication ne copie plus, à retirer de la déclaration : '.implode(', ', $notCopied));

	}

	/**
	 * Toute liste copiée est déclarée, comme date ou comme liste, et une liste bornée l'est par la
	 * copie : trois nombres sur une copie qui n'a plus que deux dates en garderaient un que l'étape
	 * `range` refuse.
	 */
	public function testEveryCopiedListIsDeclared(): void {

		$lists = [];

		foreach(ContractLib::getPropertiesUpdate() as $property) {

			if(Contract::model()->getPropertyType($property) === 'json') {
				$lists[] = $property;
			}

		}

		$declared = [...array_keys(self::DATES_IN_JSON), ...array_keys(self::LISTS_IN_JSON)];

		$missing = array_diff($lists, $declared);
		$stale = array_diff($declared, $lists);

		$this->assertEquals([], array_values($missing), 'listes que la duplication copie sans déclaration, à déclarer dans DATES_IN_JSON ou LISTS_IN_JSON : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'listes déclarées que la duplication ne copie plus : '.implode(', ', $stale));

		$this->assertEquals([1, 2], ContractLib::getPaymentCountsBounded([1, 2, 3], ['2027-01-07', '2027-02-04']), 'la copie garde des nombres au-delà de ses dates');

	}

	public function testEveryPropertyIsDeclaredOrUpdated(): void {

		$properties = Contract::model()->getProperties();

		$this->assertTrue($properties !== [], 'le modèle Contract ne rend plus aucune propriété');

		$updated = ContractLib::getPropertiesUpdate();
		$outside = array_values(array_diff($properties, $updated));

		$declared = array_keys(self::OUTSIDE_UPDATE);

		$missing = array_diff($outside, $declared);
		$stale = array_diff($declared, $outside);

		$this->assertEquals([], array_values($missing), 'propriétés de Contract hors des réglages et non déclarées, donc perdues par la duplication : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'propriétés déclarées hors des réglages que Contract ne porte plus, ou qui ont rejoint getPropertiesUpdate() : '.implode(', ', $stale));

	}

}
?>
