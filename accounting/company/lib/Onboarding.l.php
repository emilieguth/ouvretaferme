<?php
namespace company;

/**
 * Le parcours de démarrage de la comptabilité (« Votre structure · Votre exercice · Votre argent »).
 *
 * Trois étapes servies par une seule page (/comptabilite/parametrer), chacune postant son propre
 * formulaire : l'état d'avancement ne se stocke nulle part, il se lit dans les données que chaque
 * étape a écrites. C'est ce que fait getStep().
 */
class OnboardingLib {

	const STEP_STRUCTURE = 1;
	const STEP_FINANCIAL_YEAR = 2;
	const STEP_MONEY = 3;

	// Ce que le parcours pose dans les liens qui en sortent, pour que l'écran d'arrivée sache y
	// ramener une fois son geste fait
	const ORIGIN = 'onboarding';
	const ORIGIN_FINANCIAL_YEAR = 'financial-year';

	/**
	 * L'étape où reprendre le parcours, lue dans les données.
	 *
	 * L'étape 1 est faite quand la forme juridique est connue, que les informations légales
	 * exigées par isLegalInfo() sont là, et qu'une structure française porte son SIRET — le
	 * parcours l'exige (« on a forcément un SIREN », décidé le 2026-09-01, puis « SIRET uniquement »
	 * le même jour au soir : l'écran demande directement le SIRET), y compris pour une structure
	 * au statut non légal qu'isLegalInfo() exempterait. Elle exige aussi la réponse sur la TVA :
	 * l'exercice créé à l'étape 2 la reçoit, et le produit ne répond jamais à la place de la
	 * structure (décidé le 2026-09-29). L'étape 2 est faite quand un exercice existe.
	 */
	public static function getStep(\structure\Structure $eStructure): int {

		if(
			$eStructure['legalCategory'] === NULL
			or $eStructure->isLegalInfo() === FALSE
			or ($eStructure->isFrance() and $eStructure['siret'] === NULL)
			or $eStructure->conf()['hasVat'] === NULL
		) {
			return self::STEP_STRUCTURE;
		}

		if($eStructure->conf(\structure\Feature::class)['hasFinancialYears'] === FALSE) {
			return self::STEP_FINANCIAL_YEAR;
		}

		return self::STEP_MONEY;

	}

	/**
	 * L'étape 3 est-elle faite ?
	 *
	 * Le critère tranché le 31/08 est le matériel branché (un compte bancaire ou un cahier de
	 * caisse), élargi aux structures qui ont déjà écrit : celles qui ont choisi « écrire sans banque
	 * ni caisse » ne doivent pas être ramenées au parcours à chaque visite (écart 2 du plan). Un
	 * compte désactivé compte, une étape franchie ne se défaisant pas (CL-105) ; seul un compte
	 * INITIALIZING, connexion jamais aboutie, ne compte pas.
	 *
	 * À n'appeler que sur une structure dont la base comptable existe (hasAccounting).
	 */
	public static function isMoneyStepDone(\structure\Structure $eStructure): bool {

		\structure\StructureLib::connectDatabase($eStructure);

		return (
			\journal\Operation::model()->exists()
			or \bank\BankAccount::model()->whereStatus('!=', \bank\BankAccount::INITIALIZING)->exists()
			or \cash\Register::model()->exists()
		);

	}

	/**
	 * L'écran 1 : la structure et son assujettissement à la TVA.
	 *
	 * Une seule voie, la structure enregistrée : « on a forcément un SIREN » (décidé le 2026-09-01,
	 * qui a retiré la variante « non enregistrée » — la comptabilité est réservée aux structures
	 * légales, acceptAccounting() exige isLegal()). Depuis son arbitrage du même jour au soir,
	 * l'écran demande le SIRET : c'est l'identifiant que le produit stocke, l'établissement est
	 * exact et le cas multi-établissements (l'ancien fail « several ») disparaît du parcours.
	 *
	 * Le SIRET posté est validé par l'annuaire des entreprises, qui rapporte aussi l'adresse de
	 * l'établissement, que le build de Structure exige dès que la commune est construite
	 * (`legalCity.empty`, Structure.e.php) et que l'écran ne demande pas. Un SIRET inconnu de
	 * l'annuaire est un échec de validation, pas une valeur à garder.
	 *
	 * La forme juridique est exigée : la colonne est nullable, un POST vide passerait le build
	 * sans message et l'étape se recalculerait à 1 en silence.
	 */
	public static function updateStructure(\structure\Structure $eStructure, array $input): void {

		$fw = new \FailWatch();

		// Là où l'identité légale est fermée (`StructureSetting::$legalOpen`), l'écran reprend celle de la structure
		// à la place de ce qui est posté : seules la forme juridique et la TVA s'y règlent.
		if(\structure\StructureSetting::$legalOpen === FALSE) {
			$input = $eStructure->extracts(['legalName', 'siret', 'legalStreet1', 'legalPostcode', 'legalCity']) + $input;
		}

		// La propriété sort de la liste construite quand elle est vide : le build de Structure
		// loggerait sinon un second fail sans message pour la même absence.
		$legalCategoryProperties = ['legalCategory'];

		if(($input['legalCategory'] ?? '') === '') {
			\Fail::log('Onboarding::legalCategory.check');
			$legalCategoryProperties = [];
		}

		// legalName est nullable au schéma, le build accepterait donc un nom vide : la garde est
		// ici. Le cas réel est la fiche non diffusible de l'annuaire, dont le nom masqué arrive
		// NULL et laisse le champ vide à saisir (arbitrage du 2026-09-01).
		if(($input['legalName'] ?? '') === '') {
			\Fail::log('Onboarding::legalName.empty');
		}

		$properties = ['legalName', 'legalCity', 'legalCategory'];

		if($eStructure->isFrance()) {

			$siret = preg_replace('/\s+/', '', (string)($input['siret'] ?? ''));

			if($siret !== $eStructure['siret'] or $eStructure['legalStreet1'] === NULL) {

				$company = ($siret === '') ? NULL : \structure\StructureLib::getSiretApi($siret);

				if($company === NULL) {
					\Fail::log('Onboarding::siret.check');
				} else {

					$eStructure['siret'] = $company['siret'];
					$eStructure['legalStreet1'] = $company['legalStreet1'];
					$eStructure['legalStreet2'] = $company['legalStreet2'];
					$eStructure['legalPostcode'] = $company['legalPostcode'];

					array_push($properties, 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode');

					// Donner son SIRET, c'est se déclarer enregistrée : le statut légal suit
					// (c'est lui qui ouvre l'entrée Gestion, acceptAccounting()). acceptLegal()
					// borne aux structures qui peuvent l'être.
					if($eStructure->isLegal() === FALSE and $eStructure->acceptLegal()) {
						$eStructure['isLegal'] = TRUE;
						$properties[] = 'isLegal';
					}

					// L'annuaire interrogé est français : un SIRET qu'il résout établit le pays
					// mieux que la confirmation à la main de l'écran administratif, qui sinon
					// reste à faire et bloque le paramétrage de la TVA. Posé une seule fois :
					// StructureLib::update() réécrit le taux de TVA par défaut du pays à chaque
					// passage à TRUE, ce qui écraserait un taux choisi depuis.
					if($eStructure['verifiedCountry'] === FALSE) {
						$eStructure['verifiedCountry'] = TRUE;
						$properties[] = 'verifiedCountry';
					}

				}

			}

		}

		// L'adresse n'est demandée que quand l'annuaire la masque (fiche non diffusible, R11) ou
		// qu'aucun SIRET n'est exigé (hors France) : les champs postés non vides rejoignent le
		// build APRÈS la pose annuaire — la saisie de l'utilisateur gagne sur les NULL du
		// masquage. Les vides sont écartés avant : le champ voyage caché sur une fiche normale
		// et un '' effacerait l'adresse résolue.
		$propertiesAddress = [];

		foreach(['legalStreet1', 'legalPostcode'] as $property) {
			if(($input[$property] ?? '') !== '') {
				$propertiesAddress[] = $property;
			}
		}

		// L'adresse se construit AVANT la commune : le callback legalCity.empty du module lit
		// legalStreet1/legalPostcode sur l'élément, ils doivent déjà porter la saisie.
		$eStructure->build(['legalName', ...$propertiesAddress, 'legalCity', ...$legalCategoryProperties], $input);

		array_push($properties, ...array_diff($propertiesAddress, $properties));

		$eConfiguration = \structure\ConfigurationLib::readByStructure($eStructure);
		// L'étape 1 dit la TVA de l'année, et une réponse corrigée remplace la précédente avec ce qui la suit : l'écran
		// n'a pas de bloc qui montre les choix supprimés, la confirmation qu'il demande ailleurs n'a rien à dire ici.
		$propertiesConfiguration = \structure\ConfigurationLib::getPropertiesHasVat();
		$eConfiguration->build($propertiesConfiguration, ['hasVatHistoryConfirmed' => '1'] + $input);

		if($fw->ko()) {
			return;
		}

		\structure\StructureLib::update($eStructure, $properties);
		\structure\ConfigurationLib::update($eConfiguration, $propertiesConfiguration);

	}

	/**
	 * L'étape 1 date la réponse sur la TVA du 1er janvier, le premier exercice n'existant pas encore.
	 * Un premier exercice qui commence avant cette date se lirait « non renseigné » sur ses premiers
	 * mois, donc sans TVA à la saisie : la réponse de l'étape 1 vaut aussi pour lui, et s'écrit à son
	 * début (décidé le 2026-09-28). Elle prime sur une ligne plus ancienne de valeur
	 * contraire, posée par exemple depuis les réglages de commercialisation, qui garde les dates
	 * d'avant l'exercice. Un début déjà lu à la même valeur n'écrit rien, ce qui laisse une reprise
	 * FEC à une seule ligne pour tous ses exercices. Une structure sans réponse n'écrit rien.
	 */
	public static function createHasVatHistoryForFirstFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): void {

		$hasVat = \structure\ConfigurationLib::readByStructure($eStructure)['hasVat'];

		if($hasVat === NULL) {
			return;
		}

		$eConfigurationHistory = \structure\ConfigurationHistoryLib::getForDate($eStructure, 'hasVat', $eFinancialYear['startDate']);

		if($eConfigurationHistory->notEmpty() and $eConfigurationHistory['value']['hasVat'] === $hasVat) {
			return;
		}

		\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

	/**
	 * L'écran 2 revisité sur un exercice déjà créé : la tenue, le régime et le type restent
	 * modifiables tant que l'exercice n'a aucune écriture, comme le promet l'écran et comme le
	 * permet le panneau de l'exercice. La liste se lit dans `getPropertiesUpdate()`, qui porte la
	 * règle des écritures pour les deux chemins. Les dates n'y entrent pas : elles se changent au
	 * panneau de l'exercice, tant que `FinancialYearLib::getDatesLock()` ne rend rien.
	 *
	 * Au livre des recettes, l'écran ne poste pas de régime, les tuiles du régime étant masquées : un
	 * régime micro se garde, un régime réel cède la place au micro-BA, le régime que prend un livre
	 * des recettes créé depuis cet écran (`FinancialYearLib::createCashReceiptsYear()`), sans impôt.
	 */
	public static function updateFinancialYear(\financialYear\FinancialYear $eFinancialYear, array $input): void {

		$eFinancialYear['eOld'] = clone $eFinancialYear;
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		$isCashReceipts = (($input['accountingMode'] ?? NULL) === \financialYear\FinancialYear::CASH_RECEIPTS);

		$properties = array_values(array_intersect(
			$isCashReceipts ? ['taxSystem', 'incomeTax', 'accountingMode', 'accountingType'] : ['taxSystem', 'accountingMode', 'accountingType'],
			\financialYear\FinancialYearLib::getPropertiesUpdate(self::ORIGIN)($eFinancialYear)
		));

		if(in_array('accountingMode', $properties, TRUE) === FALSE) {
			throw new \NotExpectedAction('Financial year #'.$eFinancialYear['id'].' has operations');
		}

		if($isCashReceipts) {
			$input['taxSystem'] = $eFinancialYear->isMicro() ? $eFinancialYear['taxSystem'] : \financialYear\FinancialYear::MICRO_BA;
			// Un micro ne porte pas d'impôt (`incomeTax.micro`) : celui qu'un réel avait reçu au panneau part avec lui
			$input['incomeTax'] = NULL;
		}

		$fw = new \FailWatch();

		$eFinancialYear->build($properties, $input, new \PropertyList('update', self::ORIGIN));

		$fw->validate();

		// Revenir sur l'écran sans rien changer ne doit pas laisser une modification vide au journal de sécurité
		$propertiesChanged = array_values(array_filter($properties, fn(string $property) => $eFinancialYear[$property] !== $eFinancialYear['eOld'][$property]));

		if($propertiesChanged === []) {
			return;
		}

		\financialYear\FinancialYearLib::update($eFinancialYear, $propertiesChanged);

	}

	/**
	 * Le mode espèces est-il encore ouvrable en cahier ?
	 *
	 * Le geste de l'écran 3 n'offre aucun choix : il crée sur les espèces, et sur elles seules. Il
	 * n'a donc rien à proposer quand ce mode a été désactivé dans les moyens de règlement, ou quand
	 * un autre cahier actif le retient déjà. Sans cette question, createRegister() est appelée pour
	 * un refus certain.
	 */
	public static function acceptRegister(\structure\Structure $eStructure): bool {

		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		return (
			$eMethodCash->notEmpty() and
			\cash\RegisterLib::getPaymentMethods($eStructure)->offsetExists($eMethodCash['id'])
		);

	}

	/**
	 * Le geste « Ouvrir mon cahier de caisse » de l'écran 3 : un cahier créé sans formulaire.
	 *
	 * Les défauts sont ceux que le formulaire de création propose déjà : espèces
	 * (Register.u.php:102), comptabilisation selon la tenue de l'exercice courant
	 * (cash/page/register.p.php:14), et le compte de caisse du plan quand elle est active.
	 *
	 * Idempotent : un cahier d'espèces actif existant est rendu tel quel, un retour en arrière
	 * dans le parcours ou un double clic ne crée pas de doublon.
	 */
	public static function createRegister(\structure\Structure $eStructure): \cash\Register {

		\structure\StructureLib::connectDatabase($eStructure);

		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		$eRegisterExisting = \cash\Register::model()
			->select(\cash\Register::getSelection())
			->wherePaymentMethod($eMethodCash)
			->whereStatus(\cash\Register::ACTIVE)
			->get();

		if($eRegisterExisting->notEmpty()) {
			return $eRegisterExisting;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());
		// Au livre des recettes, le cahier reçoit son compte à sa création (`RegisterLib::create()`)
		$hasAccounts = ($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts() === FALSE);

		// Un compte à lui, qu'aucun autre cahier ni aucune écriture n'emploie : le cahier le crée au plan
		$accountNumber = $hasAccounts ? \cash\RegisterLib::getAccountNumberFree(\cash\RegisterLib::getAccountClass($eMethodCash), new \cash\Register()) : NULL;

		$eRegister = new \cash\Register();

		$fw = new \FailWatch();

		$eRegister->build(['paymentMethod', 'hasAccounts', 'accountNumber'], [
			'paymentMethod' => $eMethodCash['id'],
			'hasAccounts' => $hasAccounts,
			'accountNumber' => $accountNumber,
		]);

		$fw->validate();

		\cash\RegisterLib::create($eRegister);

		return $eRegister;

	}

}
?>
