<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Un groupe de clients supprimé quitte les campagnes qui l'avaient pour source.
 *
 * La campagne garde sa source et ses destinataires, figés à sa création, mais plus le groupe : la
 * liste des campagnes levait sur le nom d'un groupe qui n'existait plus.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CampaignGroupDelete
 */
class CampaignGroupDeleteTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

	}

	protected function getTransactionModel(): \ModuleModel {
		return Campaign::model();
	}

	public function testDeleteGroup(): void {

		$eCustomerGroup = $this->createGroup('Groupe supprimé');
		$eCustomerGroupKept = $this->createGroup('Groupe gardé');

		$eCampaign = $this->createCampaign($eCustomerGroup);
		$eCampaignKept = $this->createCampaign($eCustomerGroupKept);

		CustomerGroupLib::delete($eCustomerGroup);

		$cCampaign = Campaign::model()
			->select(['id', 'source', 'sourceGroup', 'to'])
			->whereId('IN', [$eCampaign['id'], $eCampaignKept['id']])
			->getCollection(index: 'id');

		$this->assertTrue($cCampaign[$eCampaign['id']]['sourceGroup']->empty(), 'la campagne ne garde pas le groupe supprimé');
		$this->assertEquals(Campaign::GROUP, $cCampaign[$eCampaign['id']]['source']);
		$this->assertEquals(['client@example.org'], $cCampaign[$eCampaign['id']]['to']);
		$this->assertTrue($cCampaign[$eCampaignKept['id']]['sourceGroup']->is($eCustomerGroupKept), 'la campagne d\'un autre groupe garde le sien');

	}

	protected function createGroup(string $name): CustomerGroup {

		// Monté sans build() : le test ne lit que la suppression, pas la saisie du groupe.
		$eCustomerGroup = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => $name.' '.mt_rand(),
			'type' => Customer::PRIVATE
		]);

		CustomerGroupLib::create($eCustomerGroup);

		return $eCustomerGroup;

	}

	protected function createCampaign(CustomerGroup $eCustomerGroup): Campaign {

		// Monté sans build() : build() vérifierait un contenu d'éditeur et une date de programmation que
		// ce test ne lit pas.
		$eCampaign = new Campaign([
			'structure' => $this->eStructure,
			'source' => Campaign::GROUP,
			'sourceGroup' => $eCustomerGroup,
			'to' => ['client@example.org'],
			'subject' => 'Campagne de test',
			'content' => '<p>Test</p>',
			'scheduledAt' => \Clock::datetime()
		]);

		CampaignLib::create($eCampaign);

		return $eCampaign;

	}

}
?>
