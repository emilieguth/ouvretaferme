<?php
namespace journal;

/**
 * L'historique comptable que les tests lisaient sur la structure 7, posé par chaque cas dans la
 * transaction de sa méthode et emporté par le `tearDown()`.
 *
 * Le décor F1 porte un plan comptable et ses exercices, mais ni écriture ni tiers : ce qu'un test
 * lit du journal, il l'écrit d'abord. Tout passe par les Lib après `build()` : une écriture ou un
 * tiers que la saisie refuserait (exercice clos, compte absent du plan) est refusé ici aussi.
 *
 * Les méthodes sont statiques : un test qui étend une autre base les appelle sans hériter de rien.
 */
abstract class HistoryFixtureTest extends \account\AccountingTest {

	/**
	 * Une écriture de plusieurs lignes, au journal des opérations diverses, datée du premier jour de
	 * l'exercice sauf `$date`. Chaque ligne est `[classe, type, montant]`, le compte détaillé étant la
	 * classe complétée de zéros. L'équilibre n'est pas vérifié : c'est au cas de le poser.
	 *
	 * @param array<array{0: string, 1: string, 2: float}> $lines
	 */
	public static function operations(\financialYear\FinancialYear $eFinancialYear, array $lines, ?string $date = NULL): \Collection {

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD);

		$cOperation = new \Collection();

		foreach($lines as [$accountNumber, $type, $amount]) {

			$cOperation->append(OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => $eJournalCode['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => $date ?? $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'Décor',
				'document' => 'Décor',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]));

		}

		return $cOperation;

	}

	/** Un tiers, par `build()` comme le formulaire de création, que les écritures et les balances désignent. */
	public static function thirdParty(string $name = 'Tiers du décor'): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => $name]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers '.$name.' refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Un compte du plan de l'exercice, par `build()` comme le formulaire de création, pour un compte qu'un
	 * cas suppose et que le plan de la structure peut ne pas porter : un sous-compte qu'elle crée elle-même,
	 * ou un compte posé par une reprise. `AccountLib::create()` le recopie aussi dans les exercices
	 * suivants. Un compte courant d'associé exige son tiers, l'associé. Le compte porte `createdBy`, donc
	 * l'appelant met un utilisateur en ligne avant.
	 */
	public static function account(\financialYear\FinancialYear $eFinancialYear, string $class, string $description, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): \account\Account {

		$eAccount = new \account\Account();

		$fw = new \FailWatch();

		$eAccount->build(\account\AccountLib::getPropertiesCreate()($eAccount), [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'description' => $description,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('compte '.$class.' refusé : '.json_encode($fw->get())));

		\account\AccountLib::create($eAccount);

		return $eAccount;

	}

	/**
	 * Le régime et la fréquence de TVA d'un exercice, sans lesquels la déclaration lève « Missing VAT
	 * settings ». Même chemin que l'action des réglages de TVA (`doUpdateVat`) : `prepareForVatSettings()`,
	 * `build()` puis `FinancialYearLib::update()`, sans les options de l'annuelle.
	 *
	 * L'action pose aussi `acceptUpdateVat()`, qui refuse un exercice clos ou des réglages gelés par une
	 * déclaration déposée. Le décor porte des exercices clos qui n'ont jamais reçu les réglages qu'ils auraient
	 * eus ouverts : le cas les leur rend, et `build()` contrôle les valeurs comme pour un exercice ouvert. Un
	 * exercice non assujetti, lui, ne reçoit jamais de régime dans le produit : la méthode le refuse.
	 */
	public static function vatSettings(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $vatSystem = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, string $vatFrequency = \financialYear\FinancialYear::ANNUALLY): void {

		$eFinancialYear['eOld'] = clone $eFinancialYear;
		$eFinancialYear['nOperation'] = OperationLib::countByFinancialYear($eFinancialYear);

		\financialYear\FinancialYearLib::prepareForVatSettings($eStructure, $eFinancialYear);

		if($eFinancialYear['hasVat'] === FALSE) {
			throw new \Exception('exercice '.$eFinancialYear['id'].' non assujetti : il ne reçoit pas de régime de TVA');
		}

		$fw = new \FailWatch();

		$eFinancialYear->build(['vatSystem', 'vatFrequency'], [
			'vatSystem' => $vatSystem,
			'vatFrequency' => $vatFrequency,
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('réglages de TVA refusés : '.json_encode($fw->get())));

		\financialYear\FinancialYearLib::update($eFinancialYear, ['vatSystem', 'vatFrequency']);

	}

}
?>
