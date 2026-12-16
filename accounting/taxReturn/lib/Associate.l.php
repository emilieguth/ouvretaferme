<?php
namespace taxReturn;

class AssociateLib extends AssociateCrud {

	const COPIED = 'copied';

	const LEGAL_CATEGORY_SCI = 6540;

	/**
	 * Les propriétés que demande le formulaire de l'écran, que la page pose en `form` (TaxReturnLib::getScreenForm()).
	 * La 2033 ne demande ni la naissance, qu'elle ne transmet pas (R4 du lot 2065), ni la rémunération statutaire
	 * et l'abattement jeunes agriculteurs, qui ne servent qu'au cadre F de la 2139-Ter. La 2143 demande ce que demande
	 * la 2139, naissance comprise : l'envoi EDI la transmet en AU et AV de la 2143 VER, et le contrôle 049 de l'EDI-TDFC
	 * l'exige de chaque associé personne physique, que l'envoi vérifie (TaxReturnMessageLib::getCheck()).
	 * Le type se construit avant les champs qu'il vide ou exige, le pays de naissance avant le département, et le pays avant
	 * le code postal, qui compte cinq chiffres en France.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {
		return function(Associate $e) {

			$properties = [
				'type', 'thirdParty',
				'title', 'lastName', 'usageName', 'firstNames',
				'legalCategory', 'legalName', 'siren',
				'street1', 'street2', 'country', 'postcode', 'city',
			];

			return match($e['form']) {
				TaxReturnLib::FORM_2139 => array_merge($properties, [
					'birthDate', 'birthCity', 'birthCountry', 'birthDepartment',
					'quality', 'capitalShare', 'shares', 'profitShare', 'compensation', 'interest', 'youngFarmerAllowance',
				]),
				TaxReturnLib::FORM_2143 => array_merge($properties, [
					'birthDate', 'birthCity', 'birthCountry', 'birthDepartment',
					'quality', 'capitalShare', 'shares', 'profitShare', 'compensation', 'interest', 'youngFarmerAllowance',
				]),
				TaxReturnLib::FORM_2065_2033 => array_merge($properties, [
					'quality', 'capitalShare', 'shares', 'profitShare',
				]),
			};

		};
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return self::getPropertiesCreate($origin);
	}

	public static function getLegalCategories(): array {
		return array_merge(
			array_values(array_diff(\structure\StructureSetting::CATEGORIES_JURIDIQUES, [\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL])),
			[self::LEGAL_CATEGORY_SCI]
		);
	}

	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Associate::model()
			->select(Associate::getSelection() + [
				'thirdParty' => ['name'],
				'birthCountry' => ['name'],
				'country' => ['name'],
			])
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function create(Associate $e): void {

		self::prepareLegal($e);

		parent::create($e);

	}

	public static function update(Associate $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$e['updatedBy'] = \user\ConnectionLib::getOnline();

		parent::update($e, array_merge($properties, self::prepareLegal($e), ['updatedAt', 'updatedBy']));

	}

	/**
	 * Une personne morale n'a ni naissance ni abattement jeunes agriculteurs, quelle que soit la liasse. Le
	 * formulaire de la 2033 ne construit pas ces colonnes, que build() ne vide donc pas : un associé qui y devient
	 * personne morale les garderait, et la 2139 sommerait son abattement. Rend les propriétés vidées.
	 */
	private static function prepareLegal(Associate $e): array {

		$e->expects(['type']);

		if($e['type'] !== Associate::LEGAL) {
			return [];
		}

		$e['birthDate'] = NULL;
		$e['birthCity'] = NULL;
		$e['birthDepartment'] = NULL;
		$e['birthCountry'] = new \user\Country();
		$e['youngFarmerAllowance'] = NULL;

		return ['birthDate', 'birthCity', 'birthDepartment', 'birthCountry', 'youngFarmerAllowance'];

	}

	public static function delete(Associate $e): void {

		Associate::model()->beginTransaction();

			EntryLib::deleteByAssociate($e);

			parent::delete($e);

		Associate::model()->commit();

	}

	public static function getAccountsByThirdParty(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$accounts = [];

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear)->find(fn(\account\Account $eAccount) => (
			\account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear) and
			$eAccount['status'] === \account\Account::ACTIVE and
			$eAccount['thirdParty']->notEmpty()
		));

		foreach($cAccount as $eAccount) {
			$accounts[$eAccount['thirdParty']['id']][$eAccount['class']] = \account\AccountLabelLib::pad($eAccount['class']);
		}

		return $accounts;

	}

	public static function getProposals(\Collection $cAssociate, array $accounts): \Collection {

		$thirdParties = array_diff(
			array_keys($accounts),
			$cAssociate->getColumnCollection('thirdParty')->getIds()
		);

		if($thirdParties === []) {
			return new \Collection();
		}

		return \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', $thirdParties)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	// La marque se pose même quand il n'y a rien à reprendre, sans quoi une liasse vidée à la main se
	// remplirait de nouveau à l'ouverture suivante. Sa valeur est l'exercice repris, que l'écran nomme.
	public static function copyFromPrevious(\financialYear\FinancialYear $eFinancialYear): void {

		if(self::getCopied($eFinancialYear)->notEmpty()) {
			return;
		}

		Associate::model()->beginTransaction();

			// Deux ouvertures simultanées de la liasse repriraient deux fois : le verrou sur l'exercice les
			// met en file, et la seconde trouve la marque posée par la première
			\financialYear\FinancialYear::model()
				->select(['id'])
				->whereId($eFinancialYear)
				->getForUpdate();

			if(self::getCopied($eFinancialYear)->empty()) {

				$form = self::getTargetForm($eFinancialYear);
				$copied = self::getCopiedCases($form);

				$eFinancialYearSource = self::getSource($eFinancialYear, $copied);

				if($eFinancialYearSource->notEmpty()) {
					self::copy($eFinancialYearSource, $eFinancialYear, $form, $copied);
				}

				EntryLib::create(new Entry([
					'financialYear' => $eFinancialYear,
					'code' => self::COPIED,
					'associate' => new Associate(),
					'label' => NULL,
					'value' => $eFinancialYearSource->empty() ? NULL : $eFinancialYearSource['id'],
					'text' => NULL,
					'computedText' => NULL,
				]));

			}

		Associate::model()->commit();

	}

	public static function getCopiedFrom(\financialYear\FinancialYear $eFinancialYear): \financialYear\FinancialYear {

		$eEntry = self::getCopied($eFinancialYear);

		if(
			$eEntry->empty() or
			$eEntry['value'] === NULL
		) {
			return new \financialYear\FinancialYear();
		}

		return \financialYear\FinancialYear::model()
			->select(['id', 'startDate', 'endDate'])
			->whereId((int)$eEntry['value'])
			->get();

	}

	public static function hasCopiedAssociates(\financialYear\FinancialYear $eFinancialYearCopied): bool {

		return (
			$eFinancialYearCopied->notEmpty() and
			Associate::model()
				->whereFinancialYear($eFinancialYearCopied)
				->exists()
		);

	}

	private static function getCopied(\financialYear\FinancialYear $eFinancialYear): Entry {

		return Entry::model()
			->select(['id', 'value'])
			->whereFinancialYear($eFinancialYear)
			->whereCode(self::COPIED)
			->get();

	}

	/**
	 * La liasse que dépose l'exercice qui reprend, d'après le régime enregistré dans la transaction de la reprise.
	 */
	private static function getTargetForm(\financialYear\FinancialYear $eFinancialYear): ?string {

		$eFinancialYearTarget = \financialYear\FinancialYear::model()
			->select(['taxSystem', 'accountingMode', 'incomeTax'])
			->whereId($eFinancialYear)
			->get();

		return TaxReturnLib::getForm($eFinancialYearTarget);

	}

	/**
	 * Les cases que reprend l'exercice, d'après la liasse qu'il dépose, par code écrit et avec chaque code lu à
	 * l'exercice précédent, le premier trouvé l'emportant : vers une 2143, la case de la 2143, sinon celle de la 2139
	 * qu'un exercice au réel simplifié a déposée ; vers toute autre liasse, les cases de la 2139. L'activité annexe ne
	 * compte pas : elle ne fait passer qu'à l'impôt sur les sociétés, dont aucune liasse ne reprend ces cases.
	 */
	private static function getCopiedCases(?string $form): array {

		if($form === TaxReturnLib::FORM_2143) {

			$copied = [];

			foreach(Form2143_2026Lib::COPIED_CASES as $code => $code2139) {
				$copied[$code] = [$code, $code2139];
			}

			return $copied;

		}

		return array_combine(DeclarationLib::COPIED_CASES, array_map(fn(string $code) => [$code], DeclarationLib::COPIED_CASES));

	}

	private static function getSource(\financialYear\FinancialYear $eFinancialYear, array $copied): \financialYear\FinancialYear {

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(['id', 'startDate', 'endDate'])
			->whereEndDate('<', $eFinancialYear['startDate'])
			->sort(['endDate' => SORT_DESC])
			->getCollection();

		foreach($cFinancialYear as $eFinancialYearPrevious) {

			if(
				Associate::model()->whereFinancialYear($eFinancialYearPrevious)->exists() or
				Subsidiary::model()->whereFinancialYear($eFinancialYearPrevious)->exists() or
				Entry::model()
					->whereFinancialYear($eFinancialYearPrevious)
					->whereCode('IN', array_merge(...array_values($copied)))
					->exists()
			) {
				return $eFinancialYearPrevious;
			}

		}

		return new \financialYear\FinancialYear();

	}

	private static function copy(\financialYear\FinancialYear $eFinancialYearSource, \financialYear\FinancialYear $eFinancialYear, ?string $form, array $copied): void {

		$propertiesExclude = ['id', 'financialYear', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'];

		$cAssociate = Associate::model()
			->select(Associate::getSelection())
			->whereFinancialYear($eFinancialYearSource)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cAssociate as $eAssociateSource) {

			$eAssociate = new Associate(array_diff_key($eAssociateSource->getArrayCopy(), array_flip($propertiesExclude)));
			$eAssociate['financialYear'] = $eFinancialYear;
			$eAssociate['compensation'] = NULL;
			$eAssociate['interest'] = NULL;
			$eAssociate['youngFarmerAllowance'] = NULL;

			self::create($eAssociate);

		}

		SubsidiaryLib::copyFromPrevious($eFinancialYearSource, $eFinancialYear);

		$cEntry = Entry::model()
			->select(['code', 'text'])
			->whereFinancialYear($eFinancialYearSource)
			->whereCode('IN', array_merge(...array_values($copied)))
			->whereAssociate(NULL)
			->getCollection(index: 'code');

		foreach($copied as $code => $sources) {

			foreach($sources as $source) {

				if($cEntry->offsetExists($source)) {

					EntryLib::saveCase(new Entry([
						'financialYear' => $eFinancialYear,
						'code' => $code,
						'text' => $cEntry[$source]['text'],
					]), NULL);

					break;

				}

			}

		}

	}

}
?>
