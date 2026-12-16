<?php
namespace loan;

/**
 * La lecture du document de la banque déposé à la saisie d'un emprunt ou à son recalage, en tâche de fond :
 * `ReaderLib::read()` rend ce que le document imprime, dans les valeurs de l'emprunt ou du recalage. Le reste
 * se fait ici : le compte bancaire et le tiers de la banque retrouvés pour un emprunt, puis l'écriture de la
 * lecture.
 *
 * ⚠️ Un contrat porte le nom de l'emprunteur, ses coordonnées et celles de sa banque : rien de ce que la
 * lecture rend ne passe dans une exception, celle d'une tâche de la file finissant dans `dev\Error`, et rien
 * d'autre que des nombres, des dates et des valeurs d'énumération n'est gardé. L'IBAN et le nom de la banque
 * lus ne servent qu'à retrouver un compte bancaire et un tiers de la structure, dont seuls les identifiants
 * sont gardés.
 */
class ReadLib {

	const TREAT = 'loan.read';

	/**
	 * La durée laissée à la lecture d'un document de `LoanSetting::DOCUMENT_PAGES_MAX` pages au plus, sous
	 * les deux heures de `QueueLib::EXPIRE`.
	 */
	const DURATION = 30 * 60;

	/**
	 * Ce qu'une lecture garde de ce que rend `ReaderLib::read()`, pour chaque usage : les propriétés de
	 * l'emprunt ou du recalage que la saisie préremplit. Toute autre valeur rendue, dont l'IBAN et le nom de
	 * la banque, est écartée avant l'écriture, quel que soit le lecteur déclaré.
	 */
	const VALUES = [
		Reading::CREATE => ['capital', 'releasedAt', 'rate', 'firstDueAt', 'dues', 'frequency', 'method', 'deferral', 'deferralType', 'insurance', 'fees', 'knownAt', 'knownCapital'],
		Reading::REALIGN => ['date', 'capital', 'rate', 'dues'],
	];

	/**
	 * Le consommateur de la file. `$read` remplace la lecture dans les tests, avec la signature de
	 * `ReaderLib::read()`.
	 */
	public static function treatByTask(\queue\Task $eTask, ?\Closure $read = NULL): void {

		// La file tourne hors de toute page : la lecture vit dans la base de la structure de la tâche
		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$eReading = Reading::model()
			->select(Reading::getSelection())
			->whereId($eTask['element'])
			->get();

		// Une lecture annulée pendant l'attente est supprimée, avec son fichier
		if($eReading->empty() or $eReading['status'] !== Reading::PROCESSING) {
			return;
		}

		$deadline = \Clock::timestamp() + self::DURATION;

		$read ??= ReaderLib::read(...);

		// Une lecture qui lève à chaque essai resterait en cours pour toujours, la file ne prévenant pas son
		// consommateur : au dernier essai, elle passe en lecture interrompue, et l'exception remonte quand
		// même pour que la file compte l'échec et le signale.
		try {

			$pdf = ReadingLib::getPdf($eReading) ?? throw new \Exception('Document of loan reading #'.$eReading['id'].' is missing from storage');

			$valuesRead = $read($pdf, $eReading['purpose'], $eStructure, $deadline);

			$values = NULL;

			if($valuesRead !== NULL) {

				$values = array_intersect_key($valuesRead, array_flip(self::VALUES[$eReading['purpose']]));

				// L'IBAN et le nom de la banque lus ne servent qu'au rapprochement, qui n'en garde que les identifiants
				if($eReading['purpose'] === Reading::CREATE) {
					$values += self::match($eStructure, $valuesRead);
				}

			}

			self::write($eReading, ($values === NULL) ? Reading::UNREADABLE : Reading::READ, $values ?? []);

		} catch(\queue\TaskPostponed $exception) {
			// Un report n'est pas un échec : la file ne compte pas l'essai
			throw $exception;
		} catch(\Throwable $exception) {

			if($eTask['tries'] + 1 >= \queue\QueueLib::TRIES) {
				self::write($eReading, Reading::INTERRUPTED, []);
			}

			throw $exception;

		}

	}

	/**
	 * Le compte des prélèvements et la banque de l'emprunt parmi ceux que la structure tient déjà, en
	 * comptabilité seulement, les comptes bancaires n'existant pas sans elle : le compte actif dont l'IBAN est
	 * celui du document, et le tiers qui porte le nom de la banque, ou à défaut celui de la banque du compte
	 * connecté (Q3, égalité de nom). Un rapprochement qui hésite ne propose rien : deux comptes du même IBAN
	 * laissent le compte vide, et le nom d'un tiers est unique dans le schéma (`thirdParty.yml`).
	 */
	public static function match(\structure\Structure $eStructure, array $reading): array {

		$values = [
			'bankAccount' => NULL,
			'thirdParty' => NULL,
		];

		if($eStructure->usesAccounting() === FALSE) {
			return $values;
		}

		$iban = self::getIban($reading['iban'] ?? NULL);
		$names = [$reading['banque'] ?? NULL];

		if($iban !== NULL) {

			$cBankAccount = \bank\BankAccountLib::getList()->find(fn(\bank\BankAccount $eBankAccount) => (
				$eBankAccount['status'] === \bank\BankAccount::ACTIVE and
				in_array($iban, [self::getIban($eBankAccount['iban']), self::getIban($eBankAccount['enableBankingIban'])], TRUE)
			));

			if($cBankAccount->count() === 1) {
				$eBankAccount = $cBankAccount->first();
				$values['bankAccount'] = $eBankAccount['id'];
				$names[] = $eBankAccount['aspspName'];
			}

		}

		$values['thirdParty'] = self::matchThirdParty($names);

		return $values;

	}

	/**
	 * Le premier nom lu qui est celui d'un tiers. Le nom vient du modèle, qui peut y avoir relevé celui de
	 * l'emprunteur : il passe d'abord les bornes du schéma de `ThirdParty::name`, et une requête qui échoue
	 * ne propose rien plutôt que de porter le nom jusqu'au journal des erreurs, dans le texte SQL de son
	 * exception (`QueryDatabaseException`).
	 */
	private static function matchThirdParty(array $names): ?int {

		foreach($names as $name) {

			if(is_string($name) === FALSE) {
				continue;
			}

			$name = trim($name);

			if(\thirdParty\ThirdParty::model()->check('name', $name) === FALSE) {
				continue;
			}

			try {
				$eThirdParty = \thirdParty\ThirdPartyLib::getByName($name);
			} catch(\QueryDatabaseException) {
				return NULL;
			}

			if($eThirdParty->notEmpty()) {
				return $eThirdParty['id'];
			}

		}

		return NULL;

	}

	/** Un IBAN sans espace ni séparateur, en majuscules, comme le compte bancaire le garde ; NULL quand rien ne reste. */
	private static function getIban(mixed $iban): ?string {

		if(is_string($iban) === FALSE) {
			return NULL;
		}

		$iban = mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $iban));

		return ($iban === '') ? NULL : $iban;

	}

	/**
	 * La lecture relue sous verrou n'est écrite que si elle est encore en cours : annulée pendant la
	 * lecture, elle a été supprimée et n'a plus rien à recevoir.
	 */
	private static function write(Reading $eReading, string $status, array $values): void {

		Reading::model()->beginTransaction();

		try {

			$eReadingLocked = Reading::model()
				->select(['id', 'status'])
				->whereId($eReading['id'])
				->getForUpdate();

			if($eReadingLocked->notEmpty() and $eReadingLocked['status'] === Reading::PROCESSING) {

				$eReadingLocked['status'] = $status;
				$eReadingLocked['values'] = $values;

				ReadingLib::update($eReadingLocked, ['status', 'values']);

			}

		} catch(\Throwable $exception) {
			Reading::model()->rollBack();
			throw $exception;
		}

		Reading::model()->commit();

	}

}
?>
