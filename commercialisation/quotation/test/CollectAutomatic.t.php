<?php
namespace quotation;

/**
 * Une réponse à une collecte est automatique quand seul le suivi des cotations a confirmé les prix de
 * la ferme pendant la collecte (`CollectLib::getConfirmations()`).
 *
 * Ce qui s'y prouve :
 * 1. une collecte ouverte le lit sur les confirmations : la ferme confirmée la nuit seulement répond
 *    automatiquement, à la date de la dernière nuit ; celle qui a aussi saisi répond par sa saisie,
 *    à la date de sa dernière saisie ; le décompte du réseau et celui d'un membre comptent l'une
 *    des deux réponses comme automatique ;
 * 2. la clôture arrête les deux réponses telles quelles, que la collecte relit ensuite ;
 * 3. le gel de la nuit arrête une collecte finie à sa date et écrit le nombre de ses réponses
 *    automatiques à côté de son décompte.
 *
 * Décor : `CommunityDecorTest`, un réseau où le membre a rattaché trois fermes, dont une qui ne
 * transmet pas ses prix.
 *
 * Lancement : dev/test package=quotation file=CollectAutomatic
 */
class CollectAutomaticTest extends CommunityDecorTest {

	/**
	 * Une date qui n'appartient à rien, comme dans `CollectFreezeTest` : `computeDay()` efface la
	 * journée entière avant de l'écrire, et n'a ici que le décor à calculer.
	 */
	const DATE = '2020-02-11';

	/**
	 * 1 et 2. Une collecte ouverte, puis close.
	 */
	public function testOpenThenClosed(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotationBaseActive();

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$today = \Clock::date();
		$tomorrow = date('Y-m-d', \Clock::shift('+1 day'));

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+10 days')), requested: TRUE, name: 'zzTest réponses automatiques');

		SubmissionLib::confirmQuotation($first, $eQuotation);
		$this->confirmBy($this->eUserMember, $second);

		$this->setClock($tomorrow.' 03:00:00');

		SubmissionLib::confirmQuotation($first, $eQuotation);
		SubmissionLib::confirmQuotation($second, $eQuotation);

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals(
			[TRUE, $tomorrow, FALSE, $today],
			[$data->cMember[$first['id']]['answeredAutomatic'], $data->cMember[$first['id']]['answeredAt'], $data->cMember[$second['id']]['answeredAutomatic'], $data->cMember[$second['id']]['answeredAt']],
			'la ferme confirmée la nuit seulement répond automatiquement à la dernière nuit, l\'autre par sa saisie de la veille'
		);
		$this->assertEquals([2, 1], [$data->eCollect['counts']['answered'], $data->eCollect['counts']['automatic']], 'le réseau compte deux réponses, dont une automatique');

		$userAnswers = $this->callRoute($this->eUserMember, $this->getPath())->cCollectOpen[$eCollect['id']]['userAnswers'];

		$this->assertEquals([2, 2, 1], [$userAnswers['concerned'], $userAnswers['answered'], $userAnswers['automatic']], 'le membre lit les deux réponses de ses fermes, dont une automatique');

		CollectLib::close($eCollect);

		$this->assertEquals(
			$this->sortedKeys([
				$first['id'] => ['answeredAt' => $tomorrow, 'automatic' => TRUE],
				$second['id'] => ['answeredAt' => $today, 'automatic' => FALSE],
			]),
			$this->readArrested($eCollect),
			'la clôture arrête les deux réponses telles qu\'elles se lisaient'
		);

		// Une saisie après la clôture n'entre pas dans la collecte arrêtée, le même jour compris.
		$this->confirmBy($this->eUserMember, $first);

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);

		$this->assertEquals([TRUE, 1], [$data->cMember[$first['id']]['answeredAutomatic'], $data->eCollect['answers']['automatic']], 'la collecte close se lit sur ses fermes arrêtées');

	}

	/**
	 * 3. Une collecte finie à sa date, que le gel arrête puis fige.
	 *
	 * Le gel reprend toutes les collectes finies de la dev, comme dans `CollectFreezeTest`, dont ce
	 * cas reprend le calendrier.
	 */
	public function testFrozen(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock($this->getDate(-2).' 12:00:00');

		$eQuotation = $this->getQuotationBaseActive();

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eCollect = $this->seedCollect(self::DATE, requested: TRUE, name: 'zzTest réponses automatiques gel');

		// L'écriture date la collecte par le `NOW()` de la base, que l'heure figée ne déplace pas, et
		// sa fenêtre part de ce jour : la date est posée sans `build()`, qui n'a rien à vérifier d'une
		// colonne qu'aucun formulaire n'écrit.
		Collect::model()->update($eCollect, ['createdAt' => $this->getDate(-2).' 12:00:00']);

		$this->setClock($this->getDate(-1).' 03:00:00');
		SubmissionLib::confirmQuotation($first, $eQuotation);
		$this->confirmBy($this->eUserMember, $second);

		$this->setClock(self::DATE.' 03:00:00');
		SubmissionLib::confirmQuotation($first, $eQuotation);
		SubmissionLib::confirmQuotation($second, $eQuotation);

		$this->setClock($this->getDate(1).' 00:05:00');
		CollectLib::freeze();

		$this->assertEquals(
			$this->sortedKeys([
				$first['id'] => ['answeredAt' => self::DATE, 'automatic' => TRUE],
				$second['id'] => ['answeredAt' => $this->getDate(-1), 'automatic' => FALSE],
			]),
			$this->readArrested($eCollect),
			'le gel arrête les deux réponses, avant même d\'avoir l\'arrêté de la date'
		);

		$this->setClock($this->getDate(2).' 04:20:00');
		ReferenceLib::computeDay(ReferenceLib::getCurrentDate());

		// Le gel attend le détail du jour d'arrêt (`ReferenceDailyLib::existsByDate()`), que les fermes du
		// décor, sans prix, ne donnent pas : une ligne nationale d'une ferme hors du réseau le pose, sans
		// entrer dans la collecte. Le produit écrit cette table par insertion de collection, jamais par
		// `build()`, qui n'aurait ici aucun `$_POST` à valider.
		ReferenceDailyLib::create(new ReferenceDaily([
			'date' => self::DATE,
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'response' => new Response(),
			'quotation' => $eQuotation,
			'type' => ReferenceDaily::PRIVATE,
			'level' => ReferenceDaily::COUNTRY,
			'area' => 'FR',
			'organic' => ReferenceDaily::YES,
			'productPrice' => 3.0,
		]));

		$this->setClock($this->getDate(3).' 00:05:00');
		CollectLib::freeze();

		$eCollectFrozen = Collect::model()
			->select(['answered', 'answeredAutomatic'])
			->whereId($eCollect['id'])
			->get();

		$this->assertEquals(['answered' => 2, 'answeredAutomatic' => 1], $eCollectFrozen->extracts(['answered', 'answeredAutomatic']), 'le gel écrit les deux réponses, dont une automatique');

		$answers = $this->callRoute($this->eUserAdmin, $this->getPath())->cCollectClosed[$eCollect['id']]['answers'];

		$this->assertEquals(['answered' => 2, 'automatic' => 1], array_intersect_key($answers, ['answered' => TRUE, 'automatic' => TRUE]), 'et la liste des collectes les relit');

	}

	private function getDate(int $days): string {
		return date('Y-m-d', strtotime(self::DATE.' '.sprintf('%+d', $days).' days'));
	}

	/**
	 * Une validation du formulaire par un utilisateur, qui en est l'auteur.
	 */
	private function confirmBy(\user\User $eUser, \structure\Structure $eStructureProducer): void {

		\user\ConnectionLib::setOnline($eUser);

		SubmissionLib::confirm($eStructureProducer, new \Collection());

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	private function sortedKeys(array $values): array {
		ksort($values);
		return $values;
	}

	private function readArrested(Collect $eCollect): array {

		$arrested = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id'])['arrested'];

		ksort($arrested);

		return $arrested;

	}

}
?>
