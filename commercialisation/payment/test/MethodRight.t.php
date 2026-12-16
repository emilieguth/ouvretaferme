<?php
namespace payment;

/**
 * Qui écrit un mode de règlement.
 *
 * Un mode de règlement est un réglage de la structure : seul qui la gère le crée, le modifie, le désactive ou le
 * supprime (décidé le 2026-11-17). Un membre qui vend le lit et s'en sert, sans l'écrire.
 *
 * Aucune écriture en base. Le membre connecté est injecté dans le cache de MemberLib par réflexion, comme dans
 * `base/structure/test/AccountingRights.t.php`.
 *
 * Lancement : dev/test package=payment file=MethodRight
 */
class MethodRightTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	/** Un identifiant d'utilisateur par jeu de droits : le cache de MemberLib est indexé par utilisateur. */
	private int $userId = 910000;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Les caches sont des propriétés de processus : la transaction ne les annule pas.
	 */
	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function connectAs(bool $admin, bool $selling): Method {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => \structure\Role::DENIED,
				'selling' => $selling,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		]);

		return new Method([
			'structure' => $this->eStructure,
			'status' => Method::ACTIVE,
			'fqn' => NULL,
		]);

	}

	public function testSellerReadsButDoesNotWrite(): void {

		$eMethod = $this->connectAs(admin: FALSE, selling: TRUE);

		$this->assertTrue($eMethod->canRead(), 'vendeur : lit les modes de règlement');
		$this->assertTrue($eMethod->canUse(), 'vendeur : s\'en sert sur une vente');
		$this->assertFalse($eMethod->canCreate(), 'vendeur : n\'en crée pas');
		$this->assertFalse($eMethod->canUpdate(), 'vendeur : n\'en modifie pas');
		$this->assertFalse($eMethod->canDelete(), 'vendeur : n\'en supprime pas');

	}

	public function testManagerWrites(): void {

		$eMethod = $this->connectAs(admin: TRUE, selling: FALSE);

		$this->assertTrue($eMethod->canCreate(), 'gestionnaire : crée');
		$this->assertTrue($eMethod->canUpdate(), 'gestionnaire : modifie');
		$this->assertTrue($eMethod->canDelete(), 'gestionnaire : supprime');

	}

	public function testMethodWithoutStructureIsNotWritten(): void {

		$this->connectAs(admin: TRUE, selling: FALSE);

		$eMethod = new Method(['structure' => new \structure\Structure(), 'status' => Method::ACTIVE, 'fqn' => MethodLib::TRANSFER]);

		$this->assertFalse($eMethod->canWrite(), 'un mode commun à toutes les structures ne s\'écrit par personne');

	}

}
?>
