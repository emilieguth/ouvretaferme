<?php
namespace quotation;

/**
 * L'entrée des relevés de prix d'un groupe : ce que chacun y trouve selon son droit.
 *
 * Ce qui s'y prouve :
 * 1. un administrateur entre par les répondants et trouve quatre onglets voisins, chacun à sa route ;
 *    un membre y lit les collectes de son réseau, sans aucun onglet d'administration ;
 * 2. l'ancienne page du paramétrage redirige vers l'entrée, la collecte choisie comprise ;
 * 3. ce que la liste dit au membre est éprouvé par `CollectMemberTest` ;
 * 4. la relance se compte par collecte et se pose sur sa ligne, qui porte la roue : ni sans
 *    collecte, ni avant la demande, et sur aucun onglet voisin.
 *
 * Décor : `CommunityDecorTest`.
 *
 * Lancement : dev/test package=quotation file=CommunityEntry
 */
class CommunityEntryTest extends CommunityDecorTest {

	/**
	 * 1. L'entrée et les onglets selon le droit.
	 */
	public function testEntryByRight(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$entry = $this->getPath();

		$data = $this->callRoute($this->eUserAdmin, $entry);

		$this->assertEquals([\CommunityAction::class, 'respondents'], [$data->action, $data->tab], 'un administrateur entre par les répondants');
		$this->assertTrue(isset($data->cCollectOpen) and isset($data->cCollectClosed), 'avec les collectes préparées');
		$this->assertFalse(isset($data->cMember) or isset($data->cResponse) or isset($data->cInvitationPending), 'et sans les fermes, qui ne se lisent plus que sur la page d\'une collecte');
		$this->assertFalse(isset($data->cQuotation), 'et sans le tableau des prix, que seul un membre lit à l\'entrée');

		foreach([
			'/cotations' => 'quotations',
			'/reglages' => 'settings',
			'/reglages/filieres' => 'sectors',
			'/e-mails' => 'mails',
		] as $suffix => $tab) {

			$data = $this->callRoute($this->eUserAdmin, $entry.$suffix);

			$this->assertEquals([\CommunityAction::class, $tab], [$data->action, $data->tab], 'l\'adresse '.$suffix.' rend l\'onglet '.$tab);
			$this->assertEquals($this->getUrl().$suffix, CommunityUi::urlTab($this->eStructureNetwork, $tab), 'et l\'onglet '.$tab.' pointe vers elle');

		}

		$this->assertFalse(isset($data->cMember), 'un onglet voisin ne prépare pas les répondants');
		$this->assertEquals($this->getUrl(), CommunityUi::urlTab($this->eStructureNetwork, 'respondents'), 'l\'onglet Répondants pointe vers l\'entrée');

		$data = $this->callRoute($this->eUserMember, $entry);

		$this->assertEquals([\CommunityAction::class, 'collects', FALSE], [$data->action, $data->tab, $data->manage], 'un membre entre par les collectes, sans administration');
		$this->assertTrue(isset($data->cCollectOpen) and isset($data->cCollectClosed), 'avec les collectes préparées');
		$this->assertFalse(isset($data->cMember) or isset($data->cQuotation), 'et sans les fermes du réseau ni le tableau des prix du moment');

		foreach(['/cotations', '/reglages', '/reglages/filieres'] as $suffix) {
			$data = $this->callRoute($this->eUserMember, $entry.$suffix);
			$this->assertTrue($data->action !== \CommunityAction::class, 'l\'onglet '.$suffix.' est refusé à un membre ('.$data->action.')');
		}

		// Le relevé du réseau a disparu avec son écran : l'adresse ne répond plus, pour personne.
		$this->assertEquals([], \Route::getCompatiblePages($entry.'/prix'), 'l\'adresse du relevé du réseau ne répond plus');

	}

	/**
	 * 2. L'ancienne page du paramétrage.
	 */
	public function testSettingsRedirect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/parametres');

		$this->assertEquals([\RedirectAction::class, $this->getUrl(), 'HTTP/1.1 301 Moved Permanently'], [$data->action, $data->url, $data->httpStatus], 'l\'ancienne adresse redirige vers l\'entrée, de façon permanente');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/filieres');

		$this->assertEquals([\RedirectAction::class, $this->getUrl().'/reglages/filieres', 'HTTP/1.1 301 Moved Permanently'], [$data->action, $data->url, $data->httpStatus], 'l\'ancienne adresse des filières mène aux réglages, de façon permanente');

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: FALSE, name: 'zzTest redirection');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/parametres', ['collect' => (string)$eCollect['id']]);

		$this->assertEquals(CollectUi::url($this->eStructureNetwork, $eCollect), $data->url, 'la collecte choisie mène à sa page, qui a remplacé l\'ancre de l\'onglet');

		// Un nombre illisible se lit comme absent (`var_filter()`, framework/core/Function.php) : tronqué,
		// « 12<b> » mènerait à la collecte 12 sans que personne l'ait demandée.
		foreach(['', 'abc', '0', '123', $eCollect['id'].'<b>'] as $collect) {
			$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/parametres', ['collect' => $collect]);
			$this->assertEquals($this->getUrl(), $data->url, 'une collecte vide, illisible ou étrangère au réseau (« '.$collect.' ») ramène à l\'entrée');
		}

	}

	/**
	 * 4. La relance, dans la roue de la ligne de sa collecte.
	 */
	public function testRemindByCollect(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$counted = fn(): array => CommunityLib::countRemindable($this->eStructureNetwork, CollectLib::getByCommunity($this->eStructureNetwork));

		$this->assertEquals([], $counted(), 'sans collecte, rien à relancer');

		$eCollect = $this->seedCollect($this->shift('+10 days'), requested: FALSE, name: 'zzTest relance');

		$this->assertEquals([], CommunityLib::getRemindable($this->eStructureNetwork, $eCollect), 'avant la demande, personne n\'est à relancer');
		$this->assertEquals([], $counted(), 'et la page ne compte rien');

		$this->request($eCollect);

		$reminders = count(CommunityLib::getRemindable($this->eStructureNetwork, $eCollect));

		$this->assertTrue($reminders > 0, 'après la demande, les fermes sans réponse le sont');
		$this->assertEquals([$eCollect['id'] => $reminders], $counted(), 'et le décompte les rend, indexées par collecte');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath());

		$this->assertEquals($reminders, $data->cCollect[$eCollect['id']]['remindable'], 'la page pose le décompte sur la ligne, qui porte la roue');

		foreach(['/cotations', '/reglages', '/reglages/filieres'] as $suffix) {
			$this->assertFalse(isset($this->callRoute($this->eUserAdmin, $this->getPath().$suffix)->cCollect), 'l\'onglet « '.$suffix.' » ne porte pas la liste des collectes, donc aucune relance');
		}

	}

	/**
	 * La demande posée sur la ligne, sans passer par `CollectLib::request()`, qui écrirait aux
	 * fermes du décor.
	 */
	private function request(Collect $eCollect): void {

		$eCollect['requestedAt'] = \Clock::datetime();

		CollectLib::update($eCollect, ['requestedAt']);

	}

	private function shift(string $modifier): string {
		return date('Y-m-d', \Clock::shift($modifier));
	}

}
?>
