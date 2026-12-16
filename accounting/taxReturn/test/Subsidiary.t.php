<?php
namespace taxReturn;

/**
 * Les filiales de la 2139-D (incrément 4 de la liasse fiscale, bout 3) : ce que la fiche refuse (R104,
 * SIREN à clé juste), ce qui s'écrit, et la reprise de l'exercice précédent, qui les emporte avec les
 * associés (R106).
 *
 * Tout s'écrit dans la transaction d'AccountingTest, sur les exercices 2025 et 2026 de la structure 7,
 * empruntés à la dev : une liasse ouverte en production a pu y poser des filiales, que le test retire
 * dans la transaction avant de compter.
 *
 * Ni la tenue ni l'assujettissement n'entrent dans la fiche : pas de parcours des quatre régimes ici.
 *
 * Lancement : dev/test package=taxReturn file=Subsidiary
 */
class SubsidiaryTest extends \account\AccountingTest {

	/** Paris */
	const FRANCE = 75;

	/** Un SIREN fictif dont la clé de Luhn est juste, et le même à clé fausse */
	const SIREN = '000000018';
	const SIREN_WRONG_KEY = '123456789';

	/** Un utilisateur fictif, que `testRights` fait membre sous chaque rôle comptable */
	const USER_MEMBER = 910101;

	private ?array $cMemberOnlineInitial = NULL;

	/**
	 * Une filiale porte son auteur (`createdBy`, `updatedBy`), et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Le cache des membres est une propriété de processus, que le rollback n'annule pas : le membre
	 * fictif de `testRights` suivrait les méthodes et les fichiers suivants.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** La fiche d'une filiale : chaque champ est exigé, et le SIREN se normalise puis se contrôle par sa clé. */
	public function testBuild(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$fw, $eSubsidiary] = $this->build($eFinancialYear, ['siren' => '000 000 018'] + $this->input());

		$this->assertEquals(TRUE, $fw->ok(), 'la fiche se construit');
		$this->assertEquals(self::SIREN, $eSubsidiary['siren'], 'un SIREN saisi par groupes de trois perd ses espaces');
		$this->assertEquals(12.5, (float)$eSubsidiary['share'], 'avec sa détention');

		[$fw] = $this->build($eFinancialYear, ['siren' => self::SIREN_WRONG_KEY] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::siren.key'), 'un SIREN à clé fausse est refusé');

		[$fw] = $this->build($eFinancialYear, ['siren' => '12345'] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::siren.check'), 'un SIREN a neuf chiffres');
		$this->assertEquals(FALSE, $fw->has('Subsidiary::siren.key'), 'et sa clé ne se contrôle pas derrière le refus du schéma');

		[$fw] = $this->build($eFinancialYear, ['siren' => ''] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::siren.check'), 'le SIREN est exigé : une filiale établie en France en a un');

		[$fw] = $this->build($eFinancialYear, ['share' => '100.01'] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::share.check'), 'une détention ne dépasse pas 100 %');

		[$fw] = $this->build($eFinancialYear, ['legalCategory' => (string)\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::legalCategory.check'), 'un entrepreneur individuel n\'est pas une filiale');

		[$fw] = $this->build($eFinancialYear, ['legalCategory' => ''] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::legalCategory.check'), 'la forme juridique est exigée');

		[$fw] = $this->build($eFinancialYear, ['legalName' => ''] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::legalName.check'), 'la dénomination est exigée');

		[$fw] = $this->build($eFinancialYear, ['country' => ''] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::country.check'), 'le pays est exigé');

		[$fw] = $this->build($eFinancialYear, ['country' => '999999'] + $this->input());

		$this->assertEquals(TRUE, $fw->has('Subsidiary::country.check'), 'un pays inconnu est refusé');

	}

	/** R105 : les filiales d'un exercice, dans l'ordre de saisie, se corrigent et se retirent. */
	public function testWrite(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearOther = $this->financialYearByYear('2025');

		$this->clearSubsidiaries($eFinancialYear);
		$this->clearSubsidiaries($eFinancialYearOther);

		$eSubsidiaryFirst = $this->create($eFinancialYear, $this->input());
		$eSubsidiarySecond = $this->create($eFinancialYear, ['legalName' => 'SAS La Seconde'] + $this->input());
		$this->create($eFinancialYearOther, ['legalName' => 'SARL D\'un autre exercice'] + $this->input());

		$cSubsidiary = SubsidiaryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals([$eSubsidiaryFirst['id'], $eSubsidiarySecond['id']], $cSubsidiary->getIds(), 'les filiales de l\'exercice, dans l\'ordre de saisie, sans celle d\'un autre');
		$this->assertEquals('France', $cSubsidiary->first()['country']['name'], 'avec le nom de leur pays, que la liste affiche');

		$eSubsidiary = $cSubsidiary[$eSubsidiarySecond['id']];

		$fw = new \FailWatch();
		$eSubsidiary->build(SubsidiaryLib::getPropertiesUpdate(), ['share' => '51'] + $this->input(), new \PropertyList('update'));

		$this->assertEquals(TRUE, $fw->ok(), 'la correction se construit');

		SubsidiaryLib::update($eSubsidiary, SubsidiaryLib::getPropertiesUpdate());

		$this->assertEquals(51.0, (float)SubsidiaryLib::getById($eSubsidiarySecond['id'])['share'], 'la détention corrigée est enregistrée');

		SubsidiaryLib::delete($eSubsidiary);

		$this->assertEquals([$eSubsidiaryFirst['id']], SubsidiaryLib::getByFinancialYear($eFinancialYear)->getIds(), 'la filiale retirée disparaît de l\'exercice');
		$this->assertEquals(1, Subsidiary::model()->whereFinancialYear($eFinancialYearOther)->count(), 'sans toucher à l\'autre exercice');

	}

	/** R106 : la reprise recopie les filiales de l'exercice précédent sur l'exercice ouvert, sans rien retirer de la source. */
	public function testCopyFromPrevious(): void {

		$eFinancialYearSource = $this->financialYearByYear('2025');
		$eFinancialYear = $this->financialYearByYear('2026');

		$this->clearSubsidiaries($eFinancialYearSource);
		$this->clearSubsidiaries($eFinancialYear);

		$this->create($eFinancialYearSource, $this->input());
		$this->create($eFinancialYearSource, ['legalName' => 'SAS La Seconde', 'share' => '40'] + $this->input());

		SubsidiaryLib::copyFromPrevious($eFinancialYearSource, $eFinancialYear);

		$cSubsidiary = SubsidiaryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(2, $cSubsidiary->count(), 'les deux filiales sont reprises');
		$this->assertEquals(['SARL La Filiale', 'SAS La Seconde'], array_values($cSubsidiary->getColumn('legalName')), 'dans leur ordre');
		$this->assertEquals(40.0, (float)$cSubsidiary->last()['share'], 'avec leur détention');
		$this->assertEquals(2, Subsidiary::model()->whereFinancialYear($eFinancialYearSource)->count(), 'la source garde les siennes');

	}

	/**
	 * Une filiale s'écrit avec le droit d'écrire en comptabilité, et se lit avec celui de la consulter :
	 * l'accès limité est la seule frontière entre les deux.
	 */
	public function testRights(): void {

		$eSubsidiary = new Subsidiary(['isDeposited' => FALSE]);

		$this->assertEquals(TRUE, $eSubsidiary->acceptWrite(), 'un brouillon accepte une filiale');
		$this->assertEquals(FALSE, new Subsidiary(['isDeposited' => TRUE])->acceptWrite(), 'une liasse déposée la refuse (R121)');

		$cas = [
			// [accounting, admin, lire, écrire, qui]
			[\structure\Role::DENIED, FALSE, FALSE, FALSE, 'sans accès à la comptabilité'],
			[\structure\Role::LIMITED, FALSE, TRUE, FALSE, 'en accès limité'],
			[\structure\Role::FULL, FALSE, TRUE, TRUE, 'le comptable'],
			[\structure\Role::FULL, TRUE, TRUE, TRUE, 'l\'administrateur'],
		];

		foreach($cas as [$accounting, $admin, $read, $write, $who]) {

			$this->connectAs($accounting, $admin);

			$this->assertEquals($read, $eSubsidiary->canRead(), $who.' : lire');
			$this->assertEquals($write, $eSubsidiary->canWrite(), $who.' : écrire');

		}

		\user\ConnectionLib::setOnline(new \user\User());

		$this->assertEquals(FALSE, $eSubsidiary->canRead(), 'personne de connecté ne lit de filiale');

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

	private function connectAs(string $accounting, bool $admin): void {

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER_MEMBER]));

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => $accounting,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [self::USER_MEMBER => new \Collection([$this->eStructure['id'] => $eMember])] + ($property->getValue() ?? []));

	}

	private function clearSubsidiaries(\financialYear\FinancialYear $eFinancialYear): void {

		foreach(SubsidiaryLib::getByFinancialYear($eFinancialYear) as $eSubsidiary) {
			SubsidiaryLib::delete($eSubsidiary);
		}

	}

	private function input(): array {

		return [
			'legalCategory' => '5410',
			'legalName' => 'SARL La Filiale',
			'siren' => self::SIREN,
			'share' => '12.5',
			'street1' => 'Zone artisanale',
			'street2' => '',
			'postcode' => '15130',
			'city' => 'Ytrac',
			'country' => (string)self::FRANCE,
		];

	}

	private function build(\financialYear\FinancialYear $eFinancialYear, array $input): array {

		$eSubsidiary = new Subsidiary(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eSubsidiary->build(SubsidiaryLib::getPropertiesCreate(), $input, new \PropertyList('create'));

		return [$fw, $eSubsidiary];

	}

	private function create(\financialYear\FinancialYear $eFinancialYear, array $input): Subsidiary {

		[$fw, $eSubsidiary] = $this->build($eFinancialYear, $input);

		$this->assertEquals(TRUE, $fw->ok(), 'la filiale se construit');

		SubsidiaryLib::create($eSubsidiary);

		return $eSubsidiary;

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
