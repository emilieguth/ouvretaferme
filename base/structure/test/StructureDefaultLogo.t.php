<?php
namespace structure;

/**
 * Le dessin du logo par défaut d'une structure suit ce qui le décide, à chaque écriture qui le change.
 *
 * `Structure.defaultLogo` est une valeur recopiée : le type d'un groupe, sinon la première production
 * active, sinon `none`. Une écriture des productions qui n'appellerait pas
 * `StructureLib::synchronizeDefaultLogo()` laisserait à l'écran le dessin d'un métier que la structure
 * n'a plus. Chaque écriture a donc sa méthode ici.
 *
 * Décor : les structures de `FixtureLib`. Isolation : une transaction par méthode, annulée en
 * tearDown(), qui purge ensuite le cache de 24 h des productions.
 *
 * L'appel posé dans `StructureLib::create()`, qui crée une base de structure qu'aucune transaction
 * n'annule, est éprouvé par `StructureDefaultLogoCreate.t.php`.
 *
 * Lancement : dev/test package=structure file=StructureDefaultLogo
 */
class StructureDefaultLogoTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function tearDown(): void {

		parent::tearDown();

		foreach([FixtureLib::F1, FixtureLib::F2] as $id) {
			ProductionLib::deleteCache(new Structure(['id' => $id]));
		}

	}

	private function getStructure(int $id): Structure {
		return new Structure(['id' => $id]);
	}

	private function getDefaultLogo(int $id): string {

		return Structure::model()
			->select(['defaultLogo'])
			->whereId($id)
			->get()['defaultLogo'];

	}

	private function getProduction(int $structure, string $fqn): Production {

		return new Production([
			'structure' => $this->getStructure($structure),
			'fqn' => $fqn,
			'organic' => Production::NO
		]);

	}

	/** La structure repart sans production, et son dessin de `none`. */
	private function clear(int $structure): void {
		ProductionLib::replaceCollection($this->getStructure($structure), new \Collection());
	}

	public function testReplaceWithNothingGivesNone(): void {

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'ovin'));

		$this->clear(FixtureLib::F1);

		$this->assertEquals('none', $this->getDefaultLogo(FixtureLib::F1), 'une structure sans production se dessine en feuille');

	}

	public function testCreateTakesTheFirstDeclared(): void {

		$this->clear(FixtureLib::F1);

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'ovin'));

		$this->assertEquals('ovin', $this->getDefaultLogo(FixtureLib::F1), 'la première production déclarée donne le dessin');

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'maraichage'));

		$this->assertEquals('ovin', $this->getDefaultLogo(FixtureLib::F1), 'une seconde production ne prend pas la place de la première');

	}

	public function testCreateWritesTheKeyOnTheStructureElement(): void {

		$this->clear(FixtureLib::F1);

		$eProduction = $this->getProduction(FixtureLib::F1, 'caprin');

		ProductionLib::create($eProduction);

		$this->assertEquals('caprin', $eProduction['structure']['defaultLogo'], 'la structure passée porte le dessin qui vient d\'être écrit');

	}

	public function testDeleteFallsBackToTheNext(): void {

		$this->clear(FixtureLib::F1);

		$eProduction = $this->getProduction(FixtureLib::F1, 'ovin');

		ProductionLib::create($eProduction);
		ProductionLib::create($this->getProduction(FixtureLib::F1, 'maraichage'));

		ProductionLib::delete($eProduction);

		$this->assertEquals('maraichage', $this->getDefaultLogo(FixtureLib::F1), 'la première retirée, la suivante donne le dessin');

	}

	public function testReplaceKeepsTheOrderOfTheCollection(): void {

		$this->clear(FixtureLib::F1);

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'ovin'));

		ProductionLib::replaceCollection($this->getStructure(FixtureLib::F1), new \Collection([
			$this->getProduction(FixtureLib::F1, 'legume'),
			$this->getProduction(FixtureLib::F1, 'bovin')
		]));

		$this->assertEquals('legume', $this->getDefaultLogo(FixtureLib::F1), 'la liste remplacée se lit dans l\'ordre où elle est posée');

	}

	public function testUpdateCannotChangeTheKey(): void {

		// ProductionLib::update() ne resynchronise pas le dessin : il ne faut donc pas qu'une
		// modification puisse changer le nom ou l'état d'une production.
		$properties = ProductionLib::getPropertiesUpdate();

		$this->assertFalse(in_array('fqn', $properties, TRUE));
		$this->assertFalse(in_array('status', $properties, TRUE));

	}

	public function testOtherHasItsOwnDrawing(): void {

		$this->clear(FixtureLib::F1);

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'other'));

		$this->assertEquals('other', $this->getDefaultLogo(FixtureLib::F1), 'une autre production ne se dessine pas comme une structure sans production');

	}

	public function testUnknownProductionIsDrawnAsNone(): void {

		$this->clear(FixtureLib::F1);

		// Écrit par le modèle, sans build() : build() aurait refusé ce nom, hors de Production::getAll().
		// C'est le cas éprouvé, celui d'un écrivain qui ne passe pas par build().
		$eProduction = $this->getProduction(FixtureLib::F1, 'x);url(//example.org');
		Production::model()->insert($eProduction);

		StructureLib::synchronizeDefaultLogo($this->getStructure(FixtureLib::F1));

		$this->assertEquals('none', $this->getDefaultLogo(FixtureLib::F1), 'un nom hors de la liste ne devient jamais un nom de dessin');

	}

	public function testInactiveProductionDoesNotCount(): void {

		$this->clear(FixtureLib::F1);

		$eProduction = $this->getProduction(FixtureLib::F1, 'ovin');
		$eProduction['status'] = Production::INACTIVE;

		// Écrit par le modèle, sans build() : aucune liste de ProductionLib ne construit `status`,
		// qu'aucun écran ne pose encore. Le test en veut la valeur exacte.
		Production::model()->insert($eProduction);

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'maraichage'));

		$this->assertEquals('maraichage', $this->getDefaultLogo(FixtureLib::F1), 'une production inactive ne donne pas le dessin');

	}

	public function testGroupsAreDrawnByTheirType(): void {

		$expected = [
			FixtureLib::B1 => Structure::SHOP,
			FixtureLib::A1 => Structure::AMAP,
			FixtureLib::G3 => Structure::NETWORK,
			FixtureLib::G2 => Structure::EDUCATION,
		];

		foreach($expected as $id => $defaultLogo) {

			// Écrit par le modèle : le test repart d'un dessin faux pour juger l'écriture, qu'aucun Lib ne
			// propose puisque le dessin ne se choisit pas.
			Structure::model()->update($this->getStructure($id), ['defaultLogo' => 'none']);

			StructureLib::synchronizeDefaultLogo($this->getStructure($id));

			$this->assertEquals($defaultLogo, $this->getDefaultLogo($id), 'structure '.$id);

		}

	}

	public function testTypeIsOnlyWrittenAtCreation(): void {

		// Rien ne resynchronise le dessin sur un changement de type : il ne faut donc pas qu'il y en ait.
		foreach([FixtureLib::F1, FixtureLib::B1, FixtureLib::A1, FixtureLib::G3] as $id) {

			$eStructure = StructureLib::getById($id);
			$properties = StructureLib::getPropertiesUpdate()($eStructure);

			$this->assertFalse(in_array('type', $properties, TRUE), 'structure '.$id);
			$this->assertFalse(in_array('communityType', $properties, TRUE), 'structure '.$id);

		}

	}

	public function testSchoolCopyFollowsTheSource(): void {

		$this->clear(FixtureLib::F1);
		$this->clear(FixtureLib::F2);

		ProductionLib::create($this->getProduction(FixtureLib::F1, 'apiculture'));

		SchoolLib::placeProfile(FixtureLib::F1, FixtureLib::F2, []);

		$this->assertEquals('apiculture', $this->getDefaultLogo(FixtureLib::F2), 'les productions copiées hors de ProductionLib donnent aussi le dessin');

	}

}
?>
