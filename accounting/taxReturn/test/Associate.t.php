<?php
namespace taxReturn;

/**
 * Les associés de la 2139-Ter (incrément 4 de la liasse fiscale) : ce que la fiche refuse (R93, R95),
 * ce que la suppression emporte (CL-137), la reprise de l'exercice précédent (R106, CL-135), les tiers
 * proposés (W9) et la part saisie d'un associé (R66).
 *
 * Le calcul du cadre F est couvert sans base par Share ; ce fichier vérifie ce qui s'écrit,
 * dans la transaction d'AccountingTest, sur les deux exercices de F5 (`FixtureLib`) : 2025 clos,
 * 2026 ouvert, et le compte courant d'associé que le décor rattache à un tiers. La reprise suppose
 * qu'aucun ne porte d'associé, de filiale ni de case reprise : F5 n'est pas dans
 * `TAX_RETURN_STRUCTURE_BETA`, donc aucun écran de liasse ne les y pose, et le test le vérifie avant de
 * s'en servir.
 *
 * Ni la tenue ni l'assujettissement n'entrent dans la fiche ni dans la reprise : le test tourne sur la
 * tenue de F5, la trésorerie, sans parcours des quatre régimes.
 *
 * Lancement : dev/test package=taxReturn file=Associate
 */
class AssociateTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Paris, pour une naissance en France */
	const FRANCE = 75;

	/** Un SIREN fictif dont la clé de Luhn est juste, et le même à clé fausse */
	const SIREN = '000000018';
	const SIREN_WRONG_KEY = '123456789';

	/**
	 * Un associé porte son auteur (`createdBy`, `updatedBy`), et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** R93 : une personne physique exige son identité et sa naissance, et ne garde aucun champ de personne morale. */
	public function testNaturalPerson(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$fw, $eAssociate] = $this->build($eFinancialYear, $this->natural() + [
			'legalCategory' => '5499',
			'legalName' => 'SARL fantôme',
			'siren' => self::SIREN,
		]);

		$this->assertEquals(TRUE, $fw->ok(), 'la fiche se construit');
		$this->assertEquals(NULL, $eAssociate['legalName'], 'la dénomination postée par un champ masqué est vidée');
		$this->assertEquals(NULL, $eAssociate['legalCategory'], 'la forme juridique aussi');
		$this->assertEquals(NULL, $eAssociate['siren'], 'et le SIREN');
		$this->assertEquals('15', $eAssociate['birthDepartment'], 'le département d\'une naissance en France');

		[$fw] = $this->build($eFinancialYear, ['birthCountry' => ''] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::birthCountry.empty'), 'le pays de naissance est exigé');

		[$fw] = $this->build($eFinancialYear, ['birthCountry' => '999999', 'country' => '999999'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::birthCountry.check'), 'un pays de naissance qui n\'existe pas');
		$this->assertEquals(TRUE, $fw->has('Associate::country.check'), 'un pays d\'adresse qui n\'existe pas');

		[$fw] = $this->build($eFinancialYear, ['thirdParty' => '999999'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::thirdParty.check'), 'un tiers qui n\'existe pas');

		[, $eAssociate] = $this->build($eFinancialYear, ['birthCountry' => (string)$this->getForeignCountry()['id']] + $this->natural());

		$this->assertEquals(NULL, $eAssociate['birthDepartment'], 'une naissance hors de France n\'a pas de département');

		foreach(['title', 'lastName', 'firstNames', 'birthDate', 'birthCity'] as $property) {

			[$fw] = $this->build($eFinancialYear, [$property => ''] + $this->natural());

			$this->assertEquals(TRUE, $fw->has('Associate::'.$property.'.empty'), $property.' est exigé pour une personne physique');

		}

		[$fw] = $this->build($eFinancialYear, ['usageName' => ''] + $this->natural());

		$this->assertEquals(TRUE, $fw->ok(), 'le nom d\'usage est facultatif');

	}

	/** R93 : une personne morale exige sa forme et sa dénomination, jamais celle d'un entrepreneur individuel. */
	public function testLegalPerson(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$fw, $eAssociate] = $this->build($eFinancialYear, $this->legal() + [
			'title' => Associate::MR,
			'lastName' => 'Fantôme',
			'birthCountry' => (string)self::FRANCE,
		]);

		$this->assertEquals(TRUE, $fw->ok(), 'la fiche se construit');
		$this->assertEquals(NULL, $eAssociate['lastName'], 'le nom posté par un champ masqué est vidé');
		$this->assertEquals(NULL, $eAssociate['title'], 'le titre aussi');
		$this->assertEquals(TRUE, $eAssociate['birthCountry']->empty(), 'et le pays de naissance');

		[$fw] = $this->build($eFinancialYear, ['legalCategory' => (string)\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL] + $this->legal());

		$this->assertEquals(TRUE, $fw->has('Associate::legalCategory.check'), 'un entrepreneur individuel n\'est pas une personne morale');

		[$fw] = $this->build($eFinancialYear, ['legalCategory' => (string)AssociateLib::LEGAL_CATEGORY_SCI] + $this->legal());

		$this->assertEquals(TRUE, $fw->ok(), 'une SCI détient des parts');

		[$fw] = $this->build($eFinancialYear, ['legalName' => ''] + $this->legal());

		$this->assertEquals(TRUE, $fw->has('Associate::legalName.empty'), 'la dénomination est exigée');

		[$fw] = $this->build($eFinancialYear, ['siren' => '12345'] + $this->legal());

		$this->assertEquals(TRUE, $fw->has('Associate::siren.check'), 'un SIREN a neuf chiffres');

		[$fw] = $this->build($eFinancialYear, ['siren' => self::SIREN_WRONG_KEY] + $this->legal());

		$this->assertEquals(TRUE, $fw->has('Associate::siren.key'), 'un SIREN à clé fausse est refusé dès la saisie');

		[$fw, $eAssociate] = $this->build($eFinancialYear, ['siren' => '000 000 018'] + $this->legal());

		$this->assertEquals(TRUE, $fw->ok(), 'un SIREN saisi par groupes de trois se construit');
		$this->assertEquals(self::SIREN, $eAssociate['siren'], 'sans ses espaces');

		[$fw] = $this->build($eFinancialYear, ['siren' => ''] + $this->legal());

		$this->assertEquals(TRUE, $fw->ok(), 'le SIREN est facultatif, pour une société établie hors de France');

	}

	/**
	 * R-126 : le nom et l'adresse refusent dès la saisie ce que l'envoi aux impôts refuserait, aux bornes des zones du
	 * message (`TdfcLib`, `\company\DgfipLib`) : la valeur à la borne passe, celle d'un caractère de plus est refusée. Un
	 * accent compte pour un caractère, comme dans le jeu ISO 8859-15 de l'envoi. Le message éprouve les mêmes bornes dans
	 * ses propres tests.
	 */
	public function testEdiLengths(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$name = \company\DgfipLib::NAME_LENGTH;
		$street = TdfcLib::STREET_NAME_LENGTH;

		foreach([
			['street1', '12 '.str_repeat('é', $street), '12 '.str_repeat('é', $street + 1)],
			['street1', str_repeat('a', $street), str_repeat('a', $street + 1)],
			['street2', str_repeat('é', $name), str_repeat('é', $name + 1)],
			['city', str_repeat('é', $name), str_repeat('é', $name + 1)],
			['usageName', str_repeat('a', $name), str_repeat('a', $name + 1)],
			['birthCity', str_repeat('a', $name), str_repeat('a', $name + 1)],
			// « Dupont », une espace, puis les prénoms, dans la même zone
			['firstNames', str_repeat('a', $name - 7), str_repeat('a', $name - 6)],
		] as [$property, $fits, $over]) {

			[$fw] = $this->build($eFinancialYear, [$property => $fits] + $this->natural());
			$this->assertEquals(TRUE, $fw->ok(), $property.' de '.mb_strlen($fits).' caractères passe');

			[$fw] = $this->build($eFinancialYear, [$property => $over] + $this->natural());
			$this->assertEquals(TRUE, $fw->has('Associate::'.$property.'.tooLong'), $property.' de '.mb_strlen($over).' caractères est refusé');

		}

		[$fw] = $this->build($eFinancialYear, ['legalName' => str_repeat('a', $name)] + $this->legal());
		$this->assertEquals(TRUE, $fw->ok(), 'une dénomination à la borne passe');

		[$fw] = $this->build($eFinancialYear, ['legalName' => str_repeat('a', $name + 1)] + $this->legal());
		$this->assertEquals(TRUE, $fw->has('Associate::legalName.tooLong'), 'une dénomination d\'un caractère de plus est refusée, la 2065 bis la servant sur une zone');

		[$fw] = $this->build($eFinancialYear, ['postcode' => '1513'] + $this->natural());
		$this->assertEquals(TRUE, $fw->has('Associate::postcode.france'), 'un code postal français a cinq chiffres');

		$foreign = (string)$this->getForeignCountry()['id'];

		[$fw] = $this->build($eFinancialYear, ['country' => $foreign, 'postcode' => 'SW1A 1AA'] + $this->natural());
		$this->assertEquals(TRUE, $fw->ok(), 'hors de France, le code postal est libre');

		[$fw] = $this->build($eFinancialYear, ['country' => $foreign, 'postcode' => str_repeat('1', TdfcLib::POSTCODE_LENGTH + 1)] + $this->natural());
		$this->assertEquals(TRUE, $fw->has('Associate::postcode.tooLong'), 'mais tient dans la zone de l\'envoi');

	}

	/** R95 : les pourcentages restent dans leurs bornes, et la rémunération statutaire est facultative. */
	public function testShares(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$fw] = $this->build($eFinancialYear, ['profitShare' => '100.5'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::profitShare.check'), 'des droits au-delà de 100 %');

		[$fw] = $this->build($eFinancialYear, ['capitalShare' => '-1'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::capitalShare.check'), 'un capital négatif');

		[$fw, $eAssociate] = $this->build($eFinancialYear, ['compensation' => ''] + $this->natural());

		$this->assertEquals(TRUE, $fw->ok(), 'sans rémunération statutaire');
		$this->assertEquals(NULL, $eAssociate['compensation'], 'elle reste vide');
		$this->assertEquals(NULL, $eAssociate['youngFarmerAllowance'], 'comme l\'abattement jeunes agriculteurs');
		$this->assertEquals(NULL, $eAssociate['interest'], 'et les intérêts statutaires (Y15)');

		[$fw, $eAssociate] = $this->build($eFinancialYear, ['interest' => '3000'] + $this->natural());

		$this->assertEquals([TRUE, 3000], [$fw->ok(), $eAssociate['interest']], 'Y15 : les intérêts statutaires d\'un associé');

		[$fw] = $this->build($eFinancialYear, ['interest' => '-1'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::interest.check'), 'Y15 : des intérêts négatifs');

		[$fw, $eAssociate] = $this->build($eFinancialYear, ['youngFarmerAllowance' => '30000'] + $this->natural());

		$this->assertEquals([TRUE, 30000], [$fw->ok(), $eAssociate['youngFarmerAllowance']], 'l\'abattement d\'un associé personne physique');

		[$fw] = $this->build($eFinancialYear, ['youngFarmerAllowance' => '-1'] + $this->natural());

		$this->assertEquals(TRUE, $fw->has('Associate::youngFarmerAllowance.check'), 'un abattement négatif');

		[$fw, $eAssociate] = $this->build($eFinancialYear, ['youngFarmerAllowance' => '30000'] + $this->legal());

		$this->assertEquals([TRUE, NULL], [$fw->ok(), $eAssociate['youngFarmerAllowance']], 'une personne morale n\'en porte pas');

	}

	/** CL-137 : supprimer un associé emporte ses parts saisies, et une part se saisit négative pour un déficit (R97). */
	public function testDeleteRemovesShares(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eAssociate = $this->create($eFinancialYear, $this->natural());

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eEntry->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => ShareLib::RESULT, 'value' => '-1200']);

		$this->assertEquals(TRUE, $fw->ok(), 'une part négative se saisit');

		foreach([ShareLib::INCOME, ShareLib::LONG_GAIN, ShareLib::CREDIT] as $code) {

			$fw = new \FailWatch();
			new Entry(['financialYear' => $eFinancialYear])->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => $code, 'value' => '-1']);

			$this->assertEquals(TRUE, $fw->has('Entry::value.positive'), 'seule la part du résultat peut être négative, pas '.$code);

		}

		EntryLib::saveShare($eEntry, -1000);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(-1200, (int)$saved['shares'][$eAssociate['id']][ShareLib::RESULT]['value'], 'la part saisie');
		$this->assertEquals(-1000, $saved['shares'][$eAssociate['id']][ShareLib::RESULT]['computed'], 'avec son calcul');

		AssociateLib::delete($eAssociate);

		$this->assertEquals(0, Entry::model()->whereAssociate($eAssociate)->count(), 'la suppression emporte les parts');

	}

	/** R66 : une part ne se saisit que pour un associé de l'exercice, et sous un code du cadre F. */
	public function testShareValidation(): void {

		$eAssociate = $this->create($this->financialYearByYear('2025'), $this->natural());

		$eEntry = new Entry(['financialYear' => $this->financialYearByYear('2026')]);

		$fw = new \FailWatch();
		$eEntry->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => ShareLib::RESULT, 'value' => '10']);

		$this->assertEquals(TRUE, $fw->has('Entry::associate.check'), 'l\'associé d\'un autre exercice');

		$eEntry = new Entry(['financialYear' => $this->financialYearByYear('2025')]);

		$fw = new \FailWatch();
		$eEntry->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => 'FM', 'value' => '10']);

		$this->assertEquals(TRUE, $fw->has('Entry::code.check'), 'une case de la 2139-B n\'est pas une part');

	}

	/** R106, CL-135 : la première ouverture reprend l'exercice précédent, une fois, sans la rémunération statutaire. */
	public function testCopyFromPrevious(): void {

		$eFinancialYearSource = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYear)->count(), '2026 n\'a encore aucun associé');
		$this->assertEquals(TRUE, AssociateLib::getCopiedFrom($eFinancialYear)->empty(), '2026 n\'a pas encore été repris');
		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYearSource)->count(), 'ni 2025');

		$this->create($eFinancialYearSource, ['compensation' => '12000', 'interest' => '3000', 'youngFarmerAllowance' => '30000'] + $this->natural());
		$this->create($eFinancialYearSource, $this->legal());

		SubsidiaryLib::create(new Subsidiary([
			'financialYear' => $eFinancialYearSource,
			'legalCategory' => 5499,
			'legalName' => 'SARL La Filiale',
			'siren' => self::SIREN,
			'share' => 30.0,
			'street1' => '1 rue du Moulin',
			'street2' => NULL,
			'postcode' => '15130',
			'city' => 'Ytrac',
			'country' => new \user\Country(['id' => self::FRANCE]),
		]));

		EntryLib::saveCase(new Entry([
			'financialYear' => $eFinancialYearSource,
			'code' => DeclarationLib::ACTIVITY,
			'text' => 'Maraîchage',
		]), NULL);

		EntryLib::saveCase(new Entry([
			'financialYear' => $eFinancialYearSource,
			'code' => DeclarationLib::ACCOUNTANT_EMAIL,
			'text' => 'cabinet@example.org',
		]), NULL);

		AssociateLib::copyFromPrevious($eFinancialYear);

		$cAssociate = AssociateLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(2, $cAssociate->count(), 'les deux associés sont repris');
		$this->assertEquals('Dupont', $cAssociate->first()['lastName'], 'avec leur identité');
		$this->assertEquals(NULL, $cAssociate->first()['compensation'], 'sans leur rémunération statutaire, propre à l\'exercice');
		$this->assertEquals(NULL, $cAssociate->first()['youngFarmerAllowance'], 'ni leur abattement jeunes agriculteurs');
		$this->assertEquals(NULL, $cAssociate->first()['interest'], 'ni leurs intérêts statutaires (Y15)');

		$this->assertEquals(1, Subsidiary::model()->whereFinancialYear($eFinancialYear)->count(), 'la filiale est reprise');

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals('Maraîchage', $saved['entries'][DeclarationLib::ACTIVITY]['text'], 'l\'activité est reprise');
		$this->assertEquals('cabinet@example.org', $saved['entries'][DeclarationLib::ACCOUNTANT_EMAIL]['text'], 'e5 : une coordonnée du cadre C aussi');
		$this->assertEquals($eFinancialYearSource['id'], AssociateLib::getCopiedFrom($eFinancialYear)['id'], 'l\'écran nomme l\'exercice repris');
		$this->assertEquals(TRUE, AssociateLib::hasCopiedAssociates(AssociateLib::getCopiedFrom($eFinancialYear)), 'qui portait des associés');

		AssociateLib::copyFromPrevious($eFinancialYear);

		$this->assertEquals(2, Associate::model()->whereFinancialYear($eFinancialYear)->count(), 'la seconde ouverture ne reprend rien (CL-135)');

		foreach($cAssociate as $eAssociate) {
			AssociateLib::delete($eAssociate);
		}

		AssociateLib::copyFromPrevious($eFinancialYear);

		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYear)->count(), 'une liste vidée à la main ne se remplit plus');

	}

	/**
	 * Vers une 2143, un exercice précédent à la 2139 qui ne porte que des cases reprises se trouve, et ses cases
	 * s'écrivent sous le code de la 2143 (lot 2143, point 8).
	 */
	public function testCopyFrom2139To2143(): void {

		$eFinancialYearSource = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(FALSE, TaxReturnLib::getForm($this->getTaxColumns($eFinancialYearSource)) === TaxReturnLib::FORM_2143, '2025 ne dépose pas une 2143');

		$this->setForm2143($eFinancialYear);

		EntryLib::saveCase(new Entry(['financialYear' => $eFinancialYearSource, 'code' => DeclarationLib::ACTIVITY, 'text' => 'Maraîchage']), NULL);
		EntryLib::saveCase(new Entry(['financialYear' => $eFinancialYearSource, 'code' => DeclarationLib::ACCOUNTANT_EMAIL, 'text' => 'cabinet@example.org']), NULL);

		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYearSource)->count(), '2025 ne porte aucun associé');
		$this->assertEquals(0, Subsidiary::model()->whereFinancialYear($eFinancialYearSource)->count(), 'ni aucune filiale');

		AssociateLib::copyFromPrevious($eFinancialYear);

		$this->assertEquals($eFinancialYearSource['id'], AssociateLib::getCopiedFrom($eFinancialYear)['id'], 'l\'exercice qui ne porte que des cases de la 2139 est trouvé');

		$entries = EntryLib::getByFinancialYear($eFinancialYear)['entries'];

		$this->assertEquals('Maraîchage', $entries[Form2143_2026Lib::DECLARATION_ACTIVITY]['text'], 'l\'activité passe sous le code de la 2143');
		$this->assertEquals('cabinet@example.org', $entries['2143-accountantEmail']['text'], 'une coordonnée aussi');
		$this->assertEquals(FALSE, array_key_exists(DeclarationLib::ACTIVITY, $entries), 'le code de la 2139 ne s\'écrit pas');

	}

	/**
	 * D'une 2143 à la suivante, la case de la 2143 l'emporte sur celle de la 2139, et l'associé est repris avec sa
	 * naissance, que l'envoi aux impôts transmet.
	 */
	public function testCopyFrom2143To2143(): void {

		$eFinancialYearSource = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->setForm2143($eFinancialYearSource);
		$this->setForm2143($eFinancialYear);

		$this->create($eFinancialYearSource, $this->natural());

		EntryLib::saveCase(new Entry(['financialYear' => $eFinancialYearSource, 'code' => Form2143_2026Lib::DECLARATION_ACTIVITY, 'text' => 'Élevage']), NULL);
		EntryLib::saveCase(new Entry(['financialYear' => $eFinancialYearSource, 'code' => DeclarationLib::ACTIVITY, 'text' => 'Maraîchage']), NULL);

		AssociateLib::copyFromPrevious($eFinancialYear);

		$entries = EntryLib::getByFinancialYear($eFinancialYear)['entries'];

		$this->assertEquals('Élevage', $entries[Form2143_2026Lib::DECLARATION_ACTIVITY]['text'], 'la case de la 2143 l\'emporte');

		$eAssociate = AssociateLib::getByFinancialYear($eFinancialYear)->first();

		$this->assertEquals('Dupont', $eAssociate['lastName'], 'l\'associé est repris');
		$this->assertEquals(['1980-05-12', 'Aurillac', '15', FALSE], [$eAssociate['birthDate'], $eAssociate['birthCity'], $eAssociate['birthDepartment'], $eAssociate['birthCountry']->empty()], 'avec sa naissance');

	}

	/**
	 * D'une 2139 à une 2143, l'associé de la 2139 est repris avec la naissance qu'elle demandait, que la 2143 envoie
	 * aux impôts.
	 */
	public function testCopyFrom2139To2143WithBirth(): void {

		$eFinancialYearSource = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->setForm2143($eFinancialYear);

		$this->create($eFinancialYearSource, $this->natural());

		$eAssociateSource = AssociateLib::getByFinancialYear($eFinancialYearSource)->first();

		$this->assertEquals(FALSE, $eAssociateSource['birthDate'] === NULL, 'la fiche de la 2139 porte sa naissance');

		AssociateLib::copyFromPrevious($eFinancialYear);

		$eAssociate = AssociateLib::getByFinancialYear($eFinancialYear)->first();

		$this->assertEquals('Dupont', $eAssociate['lastName'], 'l\'associé est repris');
		$this->assertEquals(['1980-05-12', 'Aurillac', '15', FALSE], [$eAssociate['birthDate'], $eAssociate['birthCity'], $eAssociate['birthDepartment'], $eAssociate['birthCountry']->empty()], 'avec sa naissance');

	}

	/**
	 * La fiche d'un associé de la 2143 construit la naissance, que l'envoi aux impôts transmet (contrôle 049), et une
	 * personne physique sans naissance ne se construit pas. Le contrôle de la liasse ne la réclame pas.
	 */
	public function testForm2143WithBirth(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eAssociate = new Associate(['financialYear' => $eFinancialYear, 'form' => TaxReturnLib::FORM_2143]);

		$properties = AssociateLib::getPropertiesCreate()($eAssociate);

		$this->assertEquals(['birthDate', 'birthCity', 'birthCountry', 'birthDepartment'], array_values(array_intersect(['birthDate', 'birthCity', 'birthCountry', 'birthDepartment'], $properties)), 'la naissance');

		foreach(['birthDate', 'birthCity'] as $property) {

			$eAssociate = new Associate(['financialYear' => $eFinancialYear, 'form' => TaxReturnLib::FORM_2143]);

			$fw = new \FailWatch();
			$eAssociate->build(AssociateLib::getPropertiesCreate()($eAssociate), [$property => ''] + $this->natural(), new \PropertyList('create'));

			$this->assertEquals(TRUE, $fw->has('Associate::'.$property.'.empty'), $property.' est exigé pour une personne physique de la 2143');

		}
		$this->assertEquals(['compensation', 'interest', 'youngFarmerAllowance'], array_values(array_intersect(['compensation', 'interest', 'youngFarmerAllowance'], $properties)), 'le cadre C répartit comme le cadre F');

		$this->assertEquals([], ControlLib::getAssociateMissing(new Associate(['lastName' => 'Dupont', 'firstNames' => 'Jean', 'birthDate' => NULL, 'birthCity' => NULL]), FALSE), 'le contrôle ne la réclame pas');

	}

	/** R106 : sans exercice précédent à reprendre, la marque se pose quand même et ne nomme rien. */
	public function testCopyWithoutSource(): void {

		$eFinancialYearPrevious = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYearPrevious)->count(), '2025 ne porte aucun associé');
		$this->assertEquals(0, Subsidiary::model()->whereFinancialYear($eFinancialYearPrevious)->count(), 'ni aucune filiale');
		$this->assertEquals(0, Entry::model()->whereFinancialYear($eFinancialYearPrevious)->whereCode('IN', DeclarationLib::COPIED_CASES)->count(), 'ni case reprise');
		$this->assertEquals(TRUE, AssociateLib::getCopiedFrom($eFinancialYear)->empty(), '2026 n\'a pas encore été repris');

		AssociateLib::copyFromPrevious($eFinancialYear);

		$this->assertEquals(0, Associate::model()->whereFinancialYear($eFinancialYear)->count(), 'rien n\'est repris');
		$this->assertEquals(1, Entry::model()->whereFinancialYear($eFinancialYear)->whereCode(AssociateLib::COPIED)->count(), 'la marque est posée');
		$this->assertEquals(TRUE, AssociateLib::getCopiedFrom($eFinancialYear)->empty(), 'sans exercice repris');
		$this->assertEquals(FALSE, AssociateLib::hasCopiedAssociates(AssociateLib::getCopiedFrom($eFinancialYear)), 'donc sans associé repris');

	}

	/** Le premier exercice d'une structure n'a aucun précédent à parcourir : la marque se pose de même. */
	public function testCopyOnFirstFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->assertEquals(TRUE, \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear)->empty(), '2025 est le premier exercice');

		AssociateLib::copyFromPrevious($eFinancialYear);

		$this->assertEquals(1, Entry::model()->whereFinancialYear($eFinancialYear)->whereCode(AssociateLib::COPIED)->count(), 'la marque est posée');
		$this->assertEquals(TRUE, AssociateLib::getCopiedFrom($eFinancialYear)->empty(), 'sans exercice repris');

	}

	/** W9 : un tiers rattaché à un compte courant d'associé est proposé tant qu'aucun associé ne le porte. */
	public function testProposals(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccount = \account\Account::model()
			->select(['class', 'thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->whereClass(\account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'1')
			->get();

		if($this->assertEquals(TRUE, $eAccount->notEmpty(), 'le décor ouvre un compte courant d\'associé au plan de 2026') === FALSE) {
			return;
		}

		$eThirdParty = $eAccount['thirdParty'];

		$this->assertEquals(TRUE, $eThirdParty->notEmpty(), 'le compte courant d\'associé du décor porte son tiers');

		$accounts = AssociateLib::getAccountsByThirdParty($this->eStructure, $eFinancialYear);

		$this->assertEquals([$eAccount['class'] => \account\AccountLabelLib::pad($eAccount['class'])], $accounts[$eThirdParty['id']] ?? NULL, 'le compte courant du tiers');
		$this->assertEquals(FALSE, array_key_exists('', $accounts), 'un compte sans tiers n\'est pas lu');

		$cThirdParty = AssociateLib::getProposals(new \Collection(), $accounts);

		$this->assertEquals(TRUE, $cThirdParty->offsetExists($eThirdParty['id']), 'le tiers est proposé');

		$this->create($eFinancialYear, ['thirdParty' => (string)$eThirdParty['id']] + $this->natural());

		$cThirdParty = AssociateLib::getProposals(AssociateLib::getByFinancialYear($eFinancialYear), $accounts);

		$this->assertEquals(FALSE, $cThirdParty->offsetExists($eThirdParty['id']), 'il ne l\'est plus une fois associé');

	}

	/** Un associé à plusieurs comptes courants les nomme tous, le dernier après « et ». */
	public function testSeveralAccounts(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$classes = ['4551' => '45510000', '4552' => '45520000', '4553' => '45530000'];

		$this->assertEquals('Comptes courants 4551, 4552 et 4553', AssociateUi::getAccounts($this->eStructure, $eFinancialYear, 1, $classes, FALSE));
		$this->assertEquals('Compte courant 4551', AssociateUi::getAccounts($this->eStructure, $eFinancialYear, 1, ['4551' => '45510000'], FALSE));

	}

	/** Un associé devenu personne morale au formulaire de la 2033, qui ne construit ni la naissance ni l'abattement, les perd à l'enregistrement. */
	public function testLegalClearsNaturalColumns(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eAssociate = $this->create($eFinancialYear, ['youngFarmerAllowance' => '30000'] + $this->natural());

		$eAssociate['form'] = TaxReturnLib::FORM_2065_2033;
		$properties = AssociateLib::getPropertiesUpdate()($eAssociate);

		$fw = new \FailWatch();
		$eAssociate->build($properties, $this->legal(), new \PropertyList('update'));

		$this->assertEquals(TRUE, $fw->ok(), 'l\'associé passe en personne morale');

		AssociateLib::update($eAssociate, $properties);

		$eAssociateRead = AssociateLib::getByFinancialYear($eFinancialYear)[$eAssociate['id']];

		$this->assertEquals([NULL, NULL, NULL, TRUE, NULL], [
			$eAssociateRead['birthDate'],
			$eAssociateRead['birthCity'],
			$eAssociateRead['birthDepartment'],
			$eAssociateRead['birthCountry']->empty(),
			$eAssociateRead['youngFarmerAllowance'],
		], 'ni naissance ni abattement en base');
		$this->assertEquals(0, (int)array_sum(AssociateLib::getByFinancialYear($eFinancialYear)->getColumn('youngFarmerAllowance')), 'la somme de la 2139 ne compte plus l\'abattement');

	}

	/**
	 * Pose l'exercice au réel normal à l'impôt sur le revenu, qui dépose une 2143. Écrit sans FinancialYearLib::update() :
	 * le décor veut ce régime sur un exercice qui porte déjà des écritures, ce que le formulaire de l'exercice refuse
	 * de changer, et la transaction du test le défait.
	 */
	private function setForm2143(\financialYear\FinancialYear $eFinancialYear): void {

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$this->assertEquals(TaxReturnLib::FORM_2143, TaxReturnLib::getForm($this->getTaxColumns($eFinancialYear)), 'l\'exercice dépose une 2143');

	}

	private function getTaxColumns(\financialYear\FinancialYear $eFinancialYear): \financialYear\FinancialYear {

		return \financialYear\FinancialYear::model()
			->select(['taxSystem', 'accountingMode', 'incomeTax'])
			->whereId($eFinancialYear)
			->get();

	}

	private function natural(): array {

		return [
			'type' => Associate::NATURAL,
			'title' => Associate::MR,
			'lastName' => 'Dupont',
			'usageName' => '',
			'firstNames' => 'Jean-Baptiste',
			'birthDate' => '1980-05-12',
			'birthCity' => 'Aurillac',
			'birthDepartment' => '15',
			'birthCountry' => (string)self::FRANCE,
		] + $this->common();

	}

	private function legal(): array {

		return [
			'type' => Associate::LEGAL,
			'legalCategory' => '6598',
			'legalName' => 'GFA des Prés Hauts',
			'siren' => self::SIREN,
		] + $this->common();

	}

	private function common(): array {

		return [
			'street1' => 'Le Bourg',
			'street2' => '',
			'postcode' => '15130',
			'city' => 'Ytrac',
			'country' => (string)self::FRANCE,
			'quality' => Associate::MANAGER,
			'capitalShare' => '50',
			'shares' => '500',
			'profitShare' => '50',
			'compensation' => '',
			'interest' => '',
			'youngFarmerAllowance' => '',
		];

	}

	private function build(\financialYear\FinancialYear $eFinancialYear, array $input): array {

		$eAssociate = new Associate(['financialYear' => $eFinancialYear, 'form' => TaxReturnLib::FORM_2139]);

		$fw = new \FailWatch();
		$eAssociate->build(AssociateLib::getPropertiesCreate()($eAssociate), $input, new \PropertyList('create'));

		return [$fw, $eAssociate];

	}

	private function create(\financialYear\FinancialYear $eFinancialYear, array $input): Associate {

		[$fw, $eAssociate] = $this->build($eFinancialYear, $input);

		$this->assertEquals(TRUE, $fw->ok(), 'l\'associé se construit');

		AssociateLib::create($eAssociate);

		return $eAssociate;

	}

	private function getForeignCountry(): \user\Country {

		return \user\Country::model()
			->select(['id'])
			->whereId('NOT IN', \user\UserSetting::COUNTRY_FRANCE)
			->sort(['id' => SORT_ASC])
			->get();

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

}
?>
