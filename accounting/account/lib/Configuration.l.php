<?php
namespace account;

class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	/* La ROF d'une liasse : la catégorie de l'obligation, BA ou IS, suivie de son rang sur un à cinq chiffres (R-104,
	 * contrôle 036, vol. IV TDFC 4.5.1.5) */
	const array TAX_RETURN_ROF_PREFIXES = ['BA', 'IS'];
	const int TAX_RETURN_ROF_DIGITS = 5;

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['profileAccountNumber', 'reconciliationDifferenceAmountMax'];
	}

	/**
	 * Une ROF de liasse : BA ou IS, ou la seule catégorie donnée, suivi du rang de l'obligation (R-104).
	 */
	public static function isTaxReturnRof(string $rof, ?string $category = NULL): bool {

		$categories = ($category === NULL) ? self::TAX_RETURN_ROF_PREFIXES : [$category];

		// Le préfixe se compare entier : IS ne doit pas prendre ISGROUPE1
		return preg_match('/^('.implode('|', $categories).')[0-9]{1,'.self::TAX_RETURN_ROF_DIGITS.'}$/', $rof) === 1;

	}

	/**
	 * La ligne vit dans la base de la structure, que seule la structure connectée ouvre : la lire pour
	 * une autre lève, plutôt que de rendre les valeurs par défaut, qui seraient fausses et plausibles.
	 * Une structure sans comptabilité n'a pas les tables de ce package et rend les valeurs par défaut,
	 * comme une base où rien n'a encore été enregistré.
	 */
	public static function readByStructure(\structure\Structure $eStructure): Configuration {

		$eStructure->expects(['id']);

		if($eStructure->hasAccounting() === FALSE) {
			$eConfiguration = new Configuration();
		} else if(\structure\Structure::isConnected($eStructure)) {
			$eConfiguration = Configuration::model()
				->select(Configuration::getSelection())
				->get();
		} else {
			throw new \Exception('The accounting configuration of structure #'.$eStructure['id'].' is read without its database');
		}

		if($eConfiguration->empty()) {
			$eConfiguration = self::getDefault();
		}

		// La colonne admet NULL, que la reprise de `structureAccounting` recopie tel quel et qui dit la
		// même chose que [] : aucun profil n'a de compte. Les lecteurs parcourent un tableau.
		$eConfiguration['profileAccountNumber'] ??= [];

		return $eConfiguration;

	}

	/**
	 * Les valeurs par défaut du schéma, sans identifiant : le premier enregistrement crée la ligne.
	 */
	private static function getDefault(): Configuration {

		$eConfiguration = new Configuration();

		foreach(Configuration::model()->getProperties() as $property) {
			$eConfiguration[$property] = Configuration::model()->getDefaultValue($property);
		}

		return $eConfiguration;

	}

	// La ligne vit dans la base de la structure connectée, la seule qu'on puisse écrire
	protected static function getStructure(\Element $e): \structure\Structure {
		return \structure\Structure::getConnected();
	}

	public static function update(Configuration $e, array $properties): void {

		if(in_array('profileAccountNumber', $properties)) {

			$fw = new \FailWatch();

			// Éclaté en une propriété par champ affiché : build() ne contrôle pas l'intérieur d'un
			// JSON, et [data-wrapper] rattache l'erreur au nom du fail.
			$values = [];

			foreach(\product\Product::model()->getPropertyEnum('profile') as $profile) {
				$values[$profile.'PrivateAccountNumber'] = $e['profileAccountNumber'][$profile]['privateAccountNumber'] ?? NULL;
				$values[$profile.'ProAccountNumber'] = $e['profileAccountNumber'][$profile]['proAccountNumber'] ?? NULL;
			}

			$e->build(array_keys($values), $values);

			$fw->validate();

		}

		if(array_intersect(['proofMissingThreshold', 'proofAccountShare', 'proofAccountAmount'], $properties) !== []) {
			$e['proofThresholdsUpdatedAt'] = \Clock::datetime();
			$e['proofThresholdsUpdatedBy'] = \user\ConnectionLib::getOnline();
			$properties[] = 'proofThresholdsUpdatedAt';
			$properties[] = 'proofThresholdsUpdatedBy';
		}

		if(in_array('hasAncillaryActivity', $properties) and $e['hasAncillaryActivity'] === FALSE) {
			$e['ancillaryTaxOfficeInformedAt'] = NULL;
			$properties[] = 'ancillaryTaxOfficeInformedAt';
		}

		self::save($e, $properties);

		if(array_intersect(['vatPaymentMethod', 'vatPaymentBankAccount'], $properties) !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_VAT_PAYMENT_UPDATE, $e);
		}

	}

	/**
	 * Le compte prélevé reçoit dans le même geste ce qui lui manque pour la ligne de paiement, l'IBAN et le BIC, et la
	 * case de R-21. Un paiement par la structure elle-même ne touche aucun compte, et rend un compte vide.
	 */
	public static function buildVatPaymentBankAccount(Configuration $e, array $input): \bank\BankAccount {

		if(
			$e['vatPaymentMethod'] !== Configuration::BANK or
			$e['vatPaymentBankAccount']->empty()
		) {
			return new \bank\BankAccount();
		}

		$eBankAccount = $e['vatPaymentBankAccount'];

		// L'IBAN et le BIC se construisent avant la case, qui se redemande pour un IBAN saisi
		if(
			$eBankAccount['iban'] === NULL or
			$eBankAccount['bic'] === NULL
		) {
			$properties = ['iban', 'bic', 'paymentConfirmed'];
		} else {
			$properties = ['paymentConfirmed'];
		}

		$eBankAccount->build($properties, $input, new \PropertyList('vatPayment'));

		return $eBankAccount;

	}

	/**
	 * Le paiement réglé à l'étape Autoriser ne désigne plus un compte supprimé, et l'étape redevient à faire. Écriture
	 * de masse, donc un tableau et non l'élément, et sans `build()` : vider un réglage ne peut pas le rendre invalide.
	 */
	public static function dissociateBankAccount(\bank\BankAccount $eBankAccount): void {

		Configuration::model()
			->whereVatPaymentBankAccount($eBankAccount)
			->update([
				'vatPaymentMethod' => NULL,
				'vatPaymentBankAccount' => new \bank\BankAccount()
			]);

		self::forget(\structure\Structure::getConnected());

	}

	/**
	 * La même dissociation pour tous les comptes, que la réinitialisation qui garde les réglages supprime ensemble
	 * (`ResetLib::reset()`). Un paiement par la structure elle-même ne désigne aucun compte et reste réglé.
	 */
	public static function dissociateBankAccounts(): void {

		Configuration::model()
			->whereVatPaymentMethod(Configuration::BANK)
			->update([
				'vatPaymentMethod' => NULL,
				'vatPaymentBankAccount' => new \bank\BankAccount()
			]);

		self::forget(\structure\Structure::getConnected());

	}

	/**
	 * Retire des numéros de compte par profil ceux que `$classesKept` ne contient pas, à la
	 * réinitialisation de la comptabilité qui garde les réglages (`ResetLib::reset()`) : le plan qui les
	 * portait est effacé. Sans `build()` : retirer une valeur ne peut pas la rendre invalide, et le geste
	 * ne poste rien. Une base sans ligne n'a rien à retirer, et n'en reçoit pas.
	 */
	public static function removeAccountNumbers(array $classesKept): void {

		$eConfiguration = Configuration::model()
			->select(['id', 'profileAccountNumber'])
			->get();

		if($eConfiguration->empty() or $eConfiguration['profileAccountNumber'] === NULL) {
			return;
		}

		$profileAccountNumber = $eConfiguration['profileAccountNumber'];

		foreach($profileAccountNumber as $profile => $accountNumbers) {
			foreach($accountNumbers as $property => $accountNumber) {

				if($accountNumber !== NULL and in_array($accountNumber, $classesKept, TRUE) === FALSE) {
					$profileAccountNumber[$profile][$property] = NULL;
				}

			}
		}

		if($profileAccountNumber === $eConfiguration['profileAccountNumber']) {
			return;
		}

		$eConfiguration['profileAccountNumber'] = $profileAccountNumber;

		self::save($eConfiguration, ['profileAccountNumber']);

	}

	public static function informTaxOffice(Configuration $e): void {

		$e['ancillaryTaxOfficeInformedAt'] = \Clock::date();

		self::save($e, ['ancillaryTaxOfficeInformedAt']);

	}

	public static function resetTaxOffice(Configuration $e): void {

		$e['ancillaryTaxOfficeInformedAt'] = NULL;

		self::save($e, ['ancillaryTaxOfficeInformedAt']);

	}

	/**
	 * La ligne naît au premier enregistrement, avec toutes ses colonnes : celles qui ne sont pas
	 * enregistrées gardent la valeur par défaut que readByStructure() a posée.
	 */
	private static function save(Configuration $e, array $properties): void {

		if($e['id'] === NULL) {
			parent::create($e);
		} else {
			parent::update($e, $properties);
		}

		self::forget(\structure\Structure::getConnected());

	}

	public static function fillTaxOffice(Configuration $e, \structure\Structure $eStructure): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		$e['isAgriculturalPlan'] = ($eFinancialYear->notEmpty() and $eFinancialYear->isAgriculturalPlan());

		$e['isTaxOfficeConcerned'] = (
			$e['isAgriculturalPlan'] and
			\financialYear\FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYear) and
			in_array($eFinancialYear['vatSystem'], [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, NULL], TRUE)
		);

	}

}
?>
