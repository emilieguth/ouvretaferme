<?php
namespace company;

/**
 * La télétransmission aux impôts : les déclarations de TVA et les liasses fiscales qu'une structure envoie
 * par l'installation, et ce que les impôts en ont répondu.
 *
 * Le code ouvert ne nomme pas le package qui envoie : il se déclare en répondant à l'événement
 * `getTeletransmission` par un observateur `lib/Company.o.php` de son package, qui rend une closure par
 * opération de OPERATIONS. Une installation déclare au plus un répondant. Aucune opération ne rend ni ne
 * prend un élément du répondant : un scalaire, un tableau, une sous-requête ou un élément ouvert.
 *
 * Sans répondant, l'installation tourne encore : les écrans de l'envoi sont fermés et une lecture rend le
 * vide. Une base de structure qui porte pourtant la table des envois a envoyé quelque chose, et ce qu'elle a
 * envoyé se garde dix ans (R-15) : une lecture qui garde une écriture y lève TeletransmissionMissingException
 * au lieu de rendre « aucun envoi », qui rouvrirait l'effacement d'une déclaration ou d'un exercice envoyés.
 *
 * Le registre ne dépend d'aucune structure, d'où la mémoïsation statique sans index. La présence de la table
 * dépend de la base de la structure connectée, que `StructureLib::runAll()` change dans un même processus.
 *
 * Tests : `company/test/Teletransmission.t.php`, et `edi/test/Teletransmission.t.php` pour le répondant.
 */
class TeletransmissionLib {

	use \Notifiable;

	const OPERATIONS = [
		'isOpen',
		'isSendOpen',
		'hasActiveMandate',
		'hasPaidUnknown',
		'getDeclarationSelection',
		'whereNotSent',
		'isPending',
		'getSentDeclarations',
		'countTaxReturnsByFinancialYear',
		'hasAny',
		'hasForFinancialYear',
		'hasTaxReturnPending',
		'getDeclarationTimeline',
		'getTaxReturnTransmissions',
		'getTaxReturnRof',
	];

	// La réponse des impôts telle que la structure la lit : un rejet du seul paiement laisse la déclaration acceptée (R-100)
	const ANSWER_ACCEPTED = 'accepted';
	const ANSWER_PAYMENT_REJECTED = 'payment-rejected';
	const ANSWER_REJECTED = 'rejected';

	// Ce qu'un envoi en échec n'a pas encore déposé : la déclaration, ou la demande de remboursement partie avec elle
	const TYPE_DECLARATION = 'declaration';
	const TYPE_REFUND = 'refund';

	const TABLE = 'ediTransmission';

	private static ?array $teletransmission = NULL;

	private static array $hasTableByStructure = [];

	/**
	 * @return array<string, \Closure> vide sans répondant
	 */
	public static function getTeletransmission(): array {

		return self::$teletransmission ??= self::check(self::notify('getTeletransmission'));

	}

	/**
	 * Refuse deux répondants, une opération que OPERATIONS ne connaît pas et une opération manquante. Pure, pour
	 * être éprouvée sur des déclarations construites par un test sans toucher au registre chargé.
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

	public static function exists(): bool {

		return self::getTeletransmission() !== [];

	}

	/**
	 * L'opération, ou NULL sans répondant sur une base qui n'a jamais rien envoyé. Sans répondant sur une base qui
	 * porte la table des envois, aucune réponse n'est juste : l'opération lève.
	 */
	private static function getGuarded(string $operation): ?\Closure {

		$teletransmission = self::getTeletransmission();

		if($teletransmission !== []) {
			return $teletransmission[$operation];
		}

		$eStructure = \structure\Structure::getConnected();

		// La table se cherche dans la base que lisent les modules de la structure, et dans elle seule
		self::$hasTableByStructure[$eStructure['id']] ??= \data\SchemaLib::hasTable(\financialYear\FinancialYear::model()->getDatabase(), self::TABLE);

		if(self::$hasTableByStructure[$eStructure['id']]) {
			throw new TeletransmissionMissingException($operation);
		}

		return NULL;

	}

	// -------------------------------------------------------------------------
	// Portes des écrans
	// -------------------------------------------------------------------------

	/**
	 * Les écrans de l'envoi sont ouverts à la structure connectée : ce qui se lit et se révoque.
	 */
	public static function isOpen(): bool {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? FALSE : $teletransmission['isOpen']();

	}

	/**
	 * Ce qui part aux impôts est ouvert à la structure connectée : le mandat qui se donne et les envois.
	 */
	public static function isSendOpen(): bool {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? FALSE : $teletransmission['isSendOpen']();

	}

	/**
	 * La structure connectée a un mandat en vigueur, qui porte le paiement de ses envois.
	 */
	public static function hasActiveMandate(): bool {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? FALSE : $teletransmission['hasActiveMandate']();

	}

	/**
	 * Un remplacement rejeté laisse le reste à payer de la déclaration inconnu (R-100). Sans répondant, rien ne
	 * repart : la réponse ferme l'envoi.
	 */
	public static function hasPaidUnknown(\vat\Declaration $eDeclaration): bool {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? TRUE : $teletransmission['hasPaidUnknown']($eDeclaration);

	}

	// -------------------------------------------------------------------------
	// Lectures qui gardent une écriture
	// -------------------------------------------------------------------------

	/**
	 * Les clés `hasTransmission` et `hasTransmissionPending` de la sélection d'une déclaration, en sous-requêtes.
	 *
	 * @return array{hasTransmission: \Sql, hasTransmissionPending: \Sql}
	 */
	public static function getDeclarationSelection(): array {

		$operation = self::getGuarded('getDeclarationSelection');

		if($operation === NULL) {
			return [
				'hasTransmission' => new \Sql('FALSE', 'bool'),
				'hasTransmissionPending' => new \Sql('FALSE', 'bool'),
			];
		}

		return $operation();

	}

	/**
	 * Écarte de `$mDeclaration` les déclarations qu'un envoi désigne.
	 */
	public static function whereNotSent(\vat\DeclarationModel $mDeclaration): \vat\DeclarationModel {

		$operation = self::getGuarded('whereNotSent');

		return $operation === NULL ? $mDeclaration : $operation($mDeclaration);

	}

	/**
	 * Un envoi de la déclaration attend encore son compte rendu (R-40, R-91). L'ordre des verrous reste celui de
	 * l'appelant, et `$lock` relit les envois sous le leur.
	 */
	public static function isPending(\vat\Declaration $eDeclaration, bool $lock): bool {

		$operation = self::getGuarded('isPending');

		return $operation === NULL ? FALSE : $operation($eDeclaration, $lock);

	}

	/**
	 * Les identifiants des déclarations qu'un envoi désigne, même rejeté (R-15, R-99).
	 *
	 * @return int[]
	 */
	public static function getSentDeclarations(bool $lock): array {

		$operation = self::getGuarded('getSentDeclarations');

		return $operation === NULL ? [] : $operation($lock);

	}

	/**
	 * Le nombre de liasses envoyées, par identifiant d'exercice (R-107).
	 *
	 * @return array<int, int>
	 */
	public static function countTaxReturnsByFinancialYear(bool $lock): array {

		$operation = self::getGuarded('countTaxReturnsByFinancialYear');

		return $operation === NULL ? [] : $operation($lock);

	}

	/**
	 * La structure connectée a envoyé quelque chose aux impôts.
	 */
	public static function hasAny(bool $lock): bool {

		$operation = self::getGuarded('hasAny');

		return $operation === NULL ? FALSE : $operation($lock);

	}

	/**
	 * Un envoi désigne l'exercice, par sa liasse (R-15, R-107).
	 */
	public static function hasForFinancialYear(\financialYear\FinancialYear $eFinancialYear, bool $lock): bool {

		$operation = self::getGuarded('hasForFinancialYear');

		return $operation === NULL ? FALSE : $operation($eFinancialYear, $lock);

	}

	/**
	 * Une liasse de l'exercice attend son compte rendu : elle ne revient pas au brouillon (R-121).
	 */
	public static function hasTaxReturnPending(\financialYear\FinancialYear $eFinancialYear, bool $lock): bool {

		$operation = self::getGuarded('hasTaxReturnPending');

		return $operation === NULL ? FALSE : $operation($eFinancialYear, $lock);

	}

	// -------------------------------------------------------------------------
	// Lectures d'affichage
	// -------------------------------------------------------------------------

	/**
	 * Pose sur la déclaration ce que la frise dit de son envoi : la réponse des impôts (une de ANSWER_*, NULL tant
	 * qu'elle ne dit plus où en est la déclaration), quand et par qui le dernier envoi est parti, le jour de la
	 * réponse, l'échéance qu'elle donne, ce qu'un envoi en échec n'a pas déposé (une de TYPE_*) et le reste à payer
	 * inconnu.
	 */
	public static function fillDeclarationTimeline(\vat\Declaration $eDeclaration): void {

		$teletransmission = self::getTeletransmission();

		$timeline = ($teletransmission === []) ? [
			'transmissionAnswer' => NULL,
			'transmissionSentAt' => NULL,
			'eUserTransmissionSent' => new \user\User(),
			'transmissionAnsweredAt' => NULL,
			'transmissionLimit' => NULL,
			'transmissionFailedType' => NULL,
			'isTransmissionPaidUnknown' => FALSE,
		] : $teletransmission['getDeclarationTimeline']($eDeclaration);

		foreach(['transmissionAnswer', 'transmissionSentAt', 'eUserTransmissionSent', 'transmissionAnsweredAt', 'transmissionLimit', 'transmissionFailedType', 'isTransmissionPaidUnknown'] as $property) {
			$eDeclaration[$property] = $timeline[$property];
		}

	}

	/**
	 * Pose sur le dépôt que l'envoi de la liasse écrirait l'état des envois de son exercice (R-117 à R-121) : un envoi
	 * attend sa réponse, une liasse est acceptée, le dernier envoi est rejeté sans qu'un dépôt marqué à la main l'ait
	 * suivi, et, quand le dernier envoi a écrit le dépôt en vigueur (`eDepositCurrent`), son départ, sa réponse et son
	 * refus. Sans répondant, rien n'est parti : les écrans de l'envoi sont fermés.
	 */
	public static function fillTaxReturnTransmissions(\taxReturn\Deposit $eDeposit): void {

		$eDeposit->expects(['financialYear', 'eDepositCurrent']);

		$teletransmission = self::getTeletransmission();

		$transmissions = ($teletransmission === []) ? self::getTaxReturnTransmissionsEmpty() : $teletransmission['getTaxReturnTransmissions']($eDeposit);

		foreach(array_keys(self::getTaxReturnTransmissionsEmpty()) as $property) {
			$eDeposit[$property] = $transmissions[$property];
		}

	}

	/**
	 * L'état des envois d'une liasse qui n'est jamais partie.
	 */
	public static function getTaxReturnTransmissionsEmpty(): array {

		return [
			'hasTransmissionPending' => FALSE,
			'hasTransmissionAccepted' => FALSE,
			'isTransmissionRejected' => FALSE,
			'transmissionSentAt' => NULL,
			'transmissionAnsweredAt' => NULL,
			'isSentTransmissionRejected' => FALSE,
		];

	}

	/**
	 * La référence de la liasse que l'envoi propose pour la catégorie `$category`, NULL sans répondant.
	 */
	public static function getTaxReturnRof(\account\Configuration $eConfiguration, string $category): ?string {

		$teletransmission = self::getTeletransmission();

		return $teletransmission === [] ? NULL : $teletransmission['getTaxReturnRof']($eConfiguration, $category);

	}

}

/**
 * Une lecture d'envois sur une base qui en porte la table, dans une installation qui ne déclare aucun répondant.
 * Une installation mal câblée, jamais une donnée refusée.
 */
class TeletransmissionMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No teletransmission declared for \''.$operation.'\' on a database that holds transmissions', 500);

	}

}
?>
