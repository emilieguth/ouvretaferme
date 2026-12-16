<?php
namespace quotation;

/**
 * Un réseau exclut des relevés d'une collecte les fermes et les réponses sans compte qu'il coche dans
 * la section Fermes (`CollectLib::exclude()`).
 *
 * Ce qui s'y prouve :
 * 1. sur une collecte qui court, la ferme et la réponse cochées sortent de la liste et du décompte,
 *    et chacune garde une ligne `excluded` ;
 * 2. la confirmation de nuit, qui reconduit les prix de la ferme, ne la fait pas revenir ;
 * 3. la fin de la collecte n'arrête que les fermes retenues, sans buter sur la ligne de la ferme
 *    exclue, que l'arrêté de la date ne range plus dans le groupe ;
 * 4. sur une collecte gelée, la ferme exclue sort de la copie des réponses, le relevé se reconstruit
 *    et le décompte se refait ;
 * 5. une fois le relevé parti, l'exclusion est refusée sans rien écrire ;
 * 6. une ferme qu'aucune rangée de la collecte ne nomme, ou la collecte d'un autre réseau, est
 *    refusée, une réponse qui n'a rien envoyé dans la collecte s'en exclut à la date de sa saisie,
 *    et l'exclure de nouveau depuis une page ancienne rend un message sans rien écrire ;
 * 7. un membre du réseau qui ne l'administre pas est refusé ;
 * 8. une ferme arrêtée puis sortie du groupe, à qui le réseau ne peut plus écrire, s'exclut, et le
 *    raccourci de cochage de sa réponse la coche ;
 * 9. sur une collecte gelée par le vrai gel, aux prix connus, l'exclusion d'une réponse refait prix,
 *    médiane, fourchette, extrêmes et décompte comme sans elle, et une réponse créée après la fin,
 *    avant ou après le gel, n'entre ni dans le décompte du gel ni dans celui que l'exclusion refait.
 *
 * Décor : `CommunityDecorTest`. Ses trois fermes partagent une adresse, et la troisième ne contribue
 * pas : la seconde n'est attendue que par la boite de la première. Les cotations dont les méthodes 4 et
 * 9 posent les prix se posent dans leur transaction, au référentiel de Ouvretaferme (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=CollectExclude
 */
class CollectExcludeTest extends CommunityDecorTest {

	const EMAIL_RESPONSE = 'zztest.exclusion.sanscompte@example.org';
	const NAME_RESPONSE = 'zzTest exclusion sans compte';

	/** L'heure du gel de la méthode 8, le lendemain du jour d'arrêt de sa collecte. */
	const NOW_FREEZE = '2026-06-15 10:00:00';
	const ENDS_AT_FREEZE = '2026-06-14';
	const DEPARTMENT_FREEZE = '69';

	private function seedResponse(): Response {

		$eResponse = new Response([
			'community' => $this->eStructureNetwork,
			'name' => self::NAME_RESPONSE,
			'email' => self::EMAIL_RESPONSE,
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		return $eResponse;

	}

	/** La section Fermes telle que la page d'une collecte la prépare. */
	private function getSection(Collect $eCollect): \stdClass {
		return $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);
	}

	/** L'exclusion telle que la barre de sélection la poste. */
	private function callExclude(\user\User $eUser, Collect $eCollect, array $ids): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id'], 'ids' => $ids];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		$data = new \stdClass();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:doExcludeCollect'), $data);
			$action = 'aucune action';
		} catch(\Action $e) {
			$action = get_class($e);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

		return $action;

	}

	private function countExcluded(Collect $eCollect): array {

		return [
			CollectStructure::model()->whereCollect($eCollect)->whereExcluded(TRUE)->count(),
			CollectResponse::model()->whereCollect($eCollect)->whereExcluded(TRUE)->count(),
		];

	}

	/**
	 * 1, 2 et 3. Une collecte qui court, la nuit qui suit, puis sa fin.
	 */
	public function testOpen(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+1 day')), requested: TRUE, name: 'zzTest exclusion ouverte');
		$eResponse = $this->seedResponse();

		SubmissionLib::confirm($first, new \Collection());
		CollectResponseLib::answer($eCollect, $eResponse);

		$before = $this->getSection($eCollect);

		$this->assertTrue($before->cMember->offsetExists($first['id']) and $before->cResponse->offsetExists($eResponse['id']), 'le témoin : la ferme et la réponse sont dans la section');
		$this->assertEquals([2, 2], [$before->eCollect['counts']['answered'], $before->eCollect['counts']['total']], 'et répondent');

		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['structure-'.$first['id'], 'response-'.$eResponse['id']]), 'l\'exclusion recharge la page');
		$this->assertEquals([1, 1], $this->countExcluded($eCollect), 'une ligne exclue pour la ferme, une pour la réponse');

		$after = $this->getSection($eCollect);

		$this->assertFalse($after->cMember->offsetExists($first['id']), 'la ferme sort de la section');
		$this->assertFalse($after->cResponse->offsetExists($eResponse['id']), 'la réponse aussi');
		$this->assertTrue($after->cMember->offsetExists($second['id']), 'la ferme non cochée reste');
		$this->assertEquals([0, 1], [$after->eCollect['counts']['answered'], $after->eCollect['counts']['total']], 'reste la seconde ferme, qui n\'a plus de boite qui ait répondu pour elle');

		// La confirmation de nuit reconduit les prix de la ferme et la tient pour répondue.
		$this->setClock(date('Y-m-d', \Clock::shift('+1 day')).' 03:00:00');

		SubmissionLib::confirm($first, new \Collection());
		CollectResponseLib::answer($eCollect, $eResponse);

		$night = $this->getSection($eCollect);

		$this->assertFalse($night->cMember->offsetExists($first['id']) or $night->cResponse->offsetExists($eResponse['id']), 'la nuit ne les fait pas revenir');
		$this->assertEquals([1, 1], $this->countExcluded($eCollect), 'un nouvel envoi de la réponse laisse sa ligne exclue');

		// La fin : l'arrêt n'écrit que la seconde ferme, et ne réécrit pas la ligne exclue.
		$this->setClock(date('Y-m-d', \Clock::shift('+1 day')).' 00:05:00');

		CollectLib::arrest(CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']));

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertTrue($eCollect->isArrested(), 'la collecte est arrêtée');
		$this->assertEquals([$second['id']], array_keys($eCollect['arrested']), 'avec la seule ferme retenue');
		$this->assertEquals([2, 1], [CollectStructure::model()->whereCollect($eCollect)->count(), CollectStructure::model()->whereCollect($eCollect)->whereExcluded(TRUE)->count()], 'deux lignes, dont celle de la ferme exclue, intacte');

		$communities = CollectStructureLib::getCommunitiesByDate($eCollect->getValuationDate(), [$this->eStructureNetwork['id']]);

		$this->assertFalse(array_key_exists($first['id'], $communities), 'l\'arrêté de la date ne range pas la ferme exclue dans le groupe');

	}

	/**
	 * 4 et 5. Une collecte close et gelée, puis son relevé parti.
	 *
	 * Le gel n'est pas joué : il lit le détail de la date dans l'arrêté (`CollectFreezeTest`). Sa
	 * trace sur la ligne et sa copie des réponses sont posées ici, une par ferme arrêtée.
	 */
	public function testFrozen(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];

		$eQuotation = $this->createQuotationBase('zzTest cotation de la collecte gelée', [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]);

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+10 days')), requested: TRUE, name: 'zzTest exclusion gelée');

		SubmissionLib::confirm($first, new \Collection());

		CollectLib::close($eCollect);

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		// Le décompte que le gel aurait posé : la confirmation de la première ferme reconduit ses prix.
		$frozen = ['answered' => 1, 'answeredAutomatic' => 1, 'total' => 1];

		foreach(CollectLib::SETTINGS as $property => $setting) {
			$frozen[$property] = $eCommunity[$setting];
		}

		Collect::model()
			->whereId($eCollect['id'])
			->update($frozen);

		foreach([$first, $second] as $eStructureProducer) {

			CollectDailyLib::create(new CollectDaily([
				'collect' => $eCollect,
				'structure' => $eStructureProducer,
				'response' => NULL,
				'quotation' => $eQuotation,
				'type' => CollectDaily::PRIVATE,
				'level' => CollectDaily::COMMUNITY,
				'area' => (string)$this->eStructureNetwork['id'],
				'organic' => CollectDaily::YES,
				'active' => TRUE,
				'productPrice' => 3.0,
			]));

		}

		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['structure-'.$first['id']]), 'l\'exclusion d\'une collecte gelée recharge la page');

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([0, 1], [CollectDaily::model()->whereCollect($eCollect)->whereStructure($first)->count(), CollectDaily::model()->whereCollect($eCollect)->whereStructure($second)->count()], 'la copie perd les réponses de la ferme exclue, pas les autres');
		$this->assertEquals([0, 1], [$eCollect['answered'], $eCollect['total']], 'le décompte se refait sans elle');
		$this->assertTrue($eCollect['builtAt'] !== NULL, 'le relevé est reconstruit');
		$this->assertEquals([$second['id']], array_keys($eCollect['arrested']), 'la ferme arrêtée sort des fermes retenues');

		// Le relevé part : plus rien ne s'exclut.
		Collect::model()
			->whereId($eCollect['id'])
			->update(['reportedAt' => \Clock::datetime()]);

		$this->assertEquals(\FailAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['structure-'.$second['id']]), 'refusé une fois le relevé parti');
		$this->assertEquals([1, 0], $this->countExcluded($eCollect), 'sans rien écrire');
		$this->assertEquals(1, CollectDaily::model()->whereCollect($eCollect)->whereStructure($second)->count(), 'ni effacer');

		// Le Lib refuse aussi, sous le verrou, la page ayant été lue avant l'envoi.
		$eCollectRead = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);
		$eCollectRead['reportedAt'] = NULL;

		try {
			CollectLib::exclude($eCollectRead, new \Collection([$second['id'] => $second]), new \Collection());
			$this->assertFail('le Lib exclut après l\'envoi');
		} catch(\FailAction) {
			$this->assertEquals([1, 0], $this->countExcluded($eCollect), 'le Lib relit l\'envoi et n\'écrit rien');
		}

	}

	/**
	 * 6 et 7. Les refus de la route.
	 */
	public function testRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+10 days')), requested: TRUE, name: 'zzTest exclusion refusée');

		// La collecte d'un autre réseau, celui du décor commun.
		$eCollectOther = new Collect([
			'community' => new \structure\Structure(['id' => \structure\FixtureLib::G3]),
			'name' => 'zzTest collecte d\'un autre réseau',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
			'requestedAt' => NULL,
		]);

		CollectLib::create($eCollectOther);

		$this->assertEquals(\NotAllowedAction::class, $this->callExclude($this->eUserMember, $eCollect, ['structure-'.$first['id']]), 'refusé à un membre qui n\'administre pas le réseau');
		$this->assertEquals(\NotExpectedAction::class, $this->callExclude($this->eUserAdmin, $eCollectOther, ['structure-'.$first['id']]), 'refusé sur la collecte d\'un autre réseau');
		$this->assertEquals(\NotExpectedAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['structure-'.\structure\FixtureLib::F1, 'response-1']), 'refusé sur une ferme et une réponse qu\'aucune rangée de la collecte ne nomme');
		$this->assertEquals([0, 0], $this->countExcluded($eCollect), 'aucun refus n\'écrit');

		// Une réponse qui n'a rien envoyé dans la collecte : sa ligne prend la date de sa saisie.
		$eResponse = $this->seedResponse();

		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponse['id']]), 'le témoin : une réponse de la collecte s\'exclut');

		$eResponse = Response::model()->select(['id', 'createdAt', 'updatedAt'])->whereId($eResponse['id'])->get();
		$eCollectResponse = CollectResponse::model()->select(['answeredAt', 'excluded'])->whereCollect($eCollect)->whereResponse($eResponse)->get();

		$this->assertEquals([$eResponse['updatedAt'] ?? $eResponse['createdAt'], TRUE], [$eCollectResponse['answeredAt'], $eCollectResponse['excluded']], 'une ligne exclue, datée de la dernière saisie de la réponse');

		// Une page ouverte avant l'exclusion la coche encore : le produit le dit, sans rien écrire.
		$this->assertEquals(\FailAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponse['id']]), 'une réponse déjà exclue : un message, pas une erreur');
		$this->assertEquals([0, 1], $this->countExcluded($eCollect), 'sans rien écrire');

		// Cochée avec une ferme qui reste, l'exclusion passe pour celle-ci seule.
		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponse['id'], 'structure-'.$first['id']]), 'une réponse déjà exclue cochée avec une ferme qui reste');
		$this->assertEquals([1, 1], $this->countExcluded($eCollect), 'seule la ferme qui restait s\'exclut');

		// Une case forgée mêlée à une exclusion passée reste refusée.
		$this->assertEquals(\NotExpectedAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponse['id'], 'structure-'.\structure\FixtureLib::F1]), 'une case qu\'aucune rangée ni aucune exclusion ne nomme');

	}


	/**
	 * 8. Une collecte close, dont une ferme arrêtée a quitté le groupe depuis.
	 */
	public function testLeft(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+10 days')), requested: TRUE, name: 'zzTest exclusion ferme sortie');

		SubmissionLib::confirm($first, new \Collection());

		CollectLib::close($eCollect);

		\structure\Affiliation::model()
			->whereStructureCommunity($this->eStructureNetwork)
			->whereStructureProducer($first)
			->delete();

		$section = $this->getSection($eCollect);

		$this->assertTrue($section->cMember->offsetExists($first['id']) and $section->cMember[$first['id']]['left'], 'le témoin : la ferme sortie reste dans la section');
		$this->assertEquals([NULL, 'structure-'.$first['id']], [$section->cMember[$first['id']]['messageKey'], $section->cMember[$first['id']]['excludeKey']], 'sans case pour lui écrire, avec une case pour l\'exclure');

		// « Cocher les fermes » prend aussi les rangées qui ne s'excluent que par leur case.
		$this->assertEquals([CommunityMail::MESSAGE_ANSWERED, 1], [$section->cMember[$first['id']]['selectAnswer'], $section->eCollect['selectAnswers'][CommunityMail::MESSAGE_ANSWERED]], 'le raccourci « Ayant répondu » la compte et la coche');

		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['structure-'.$first['id']]), 'elle s\'exclut');
		$this->assertEquals([1, 0], $this->countExcluded($eCollect), 'une ligne exclue pour elle');
		$this->assertFalse($this->getSection($eCollect)->cMember->offsetExists($first['id']), 'et elle quitte la section');

	}

	/**
	 * 9. Le vrai gel, forme de `CollectRebuildTest` : six réponses sans compte du Rhône aux prix
	 * connus, sans écrêtage ni ratio pour que chaque valeur attendue se calcule à la main.
	 */
	public function testFrozenPrices(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->setClock(self::NOW_FREEZE);

		ReferenceLib::forgetCommunities();

		$month = (int)mb_substr(self::ENDS_AT_FREEZE, 5, 2);

		// En saison le mois où la collecte s'arrête
		$eQuotation = $this->createQuotationBase('zzTest cotation au vrai gel', [$month]);

		$eCollect = $this->seedCollect(self::ENDS_AT_FREEZE, TRUE, 'zzTest exclusion au vrai gel');

		Collect::model()->update($eCollect, ['departments' => [self::DEPARTMENT_FREEZE]]);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		$areas = [
			Reference::COMMUNITY => (string)$this->eStructureNetwork['id'],
			Reference::COMMUNITY_DEPARTMENT => QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], self::DEPARTMENT_FREEZE),
		];

		$responses = [];

		foreach([2.0, 3.0, 4.0, 5.0, 6.0, 10.0] as $rank => $price) {

			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest exclusion au vrai gel '.$rank,
				'email' => 'zztest.exclusion.gel.'.$rank.'@example.org',
				'legalPostcode' => '69003',
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			// Née avant la fin de la collecte, comme les réponses que le gel compte.
			Response::model()->update($eResponse, ['createdAt' => '2026-06-10 10:00:00']);

			CollectResponseLib::answer($eCollect, $eResponse);

			foreach($areas as $level => $area) {

				ReferenceDailyLib::create(new ReferenceDaily([
					'date' => self::ENDS_AT_FREEZE,
					'structure' => new \structure\Structure(),
					'response' => $eResponse,
					'quotation' => $eQuotation,
					'type' => Reference::PRIVATE,
					'level' => $level,
					'area' => $area,
					'organic' => ReferenceDaily::YES,
					'membership' => FALSE,
					'active' => FALSE,
					'productPrice' => $price,
				]));

			}

			$responses[$price] = $eResponse;

		}

		// Une réponse arrivée après la fin, avant le gel, par une autre collecte du réseau : l'arrêté
		// de la fin ne lui connait aucun prix, et le gel ne la compte pas.
		$eResponseBetween = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest exclusion entre fin et gel',
			'email' => 'zztest.exclusion.gel.entre@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => $eCountry,
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponseBetween);

		Response::model()->update($eResponseBetween, ['createdAt' => '2026-06-15 03:00:00']);

		// Les réglages posés avant le gel, qui les garde (`CollectRebuildTest`, méthode 4).
		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		CollectLib::rebuild($eCollect, [
			'minimum' => 5,
			'trimLow' => 0,
			'trimHigh' => 0,
			'ratioHigh' => '',
			'ratioLow' => '',
			'outside' => $eCommunity['quotationOutside'] ? '1' : '0',
		]);

		CollectLib::freeze();

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertTrue($eCollect->isFrozen(), 'le témoin : la collecte est gelée');

		// Le périmètre, le Rhône, ne retient que les six réponses nées avant la fin.
		$this->assertEquals([6, 6], [$eCollect['answered'], $eCollect['total']], 'au gel : six réponses, six répondues, sans celle arrivée après la fin');

		$this->assertEquals(
			['n' => 6, 'price' => 5.0, 'median' => 4.5, 'min' => 2.0, 'max' => 10.0, 'lowest' => 2.0, 'highest' => 10.0],
			$this->getFrozenPrice($eCollect, $eQuotation),
			'au gel : moyenne 30 / 6, médiane entre 4 et 5, fourchette et extrêmes de 2 à 10'
		);

		// Une réponse arrivée le lendemain du gel : le décompte refait ne la prend pas. L'horloge
		// déplace aussi le `NOW()` de la base, qui date sa création.
		$this->setClock('2026-06-16 10:00:00');

		$eResponseLate = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest exclusion après le gel',
			'email' => 'zztest.exclusion.gel.tard@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => $eCountry,
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponseLate);

		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$responses[10.0]['id']]), 'la réponse à 10 € s\'exclut');

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([5, 5], [$eCollect['answered'], $eCollect['total']], 'le décompte du gel perd une réponse, sans prendre celle arrivée depuis');

		$this->assertEquals(
			['n' => 5, 'price' => 4.0, 'median' => 4.0, 'min' => 2.0, 'max' => 6.0, 'lowest' => 2.0, 'highest' => 6.0],
			$this->getFrozenPrice($eCollect, $eQuotation),
			'sans elle : moyenne 20 / 5, médiane 4, fourchette et extrêmes de 2 à 6'
		);

		// Une seconde exclusion passe sous le seuil de cinq : la cotation quitte le relevé.
		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$responses[2.0]['id']]), 'la réponse à 2 € s\'exclut');

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([4, 4], [$eCollect['answered'], $eCollect['total']], 'le décompte perd la seconde');
		$this->assertEquals(NULL, $this->getFrozenPrice($eCollect, $eQuotation), 'quatre réponses sous un seuil de cinq : plus de prix');

		// La réponse arrivée après le gel n'y était pas comptée : l'exclure ne retire rien.
		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponseLate['id']]), 'la réponse arrivée après le gel s\'exclut');

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([4, 4], [$eCollect['answered'], $eCollect['total']], 'et le décompte ne bouge pas');

		// Celle arrivée entre la fin et le gel non plus : le gel et l'exclusion comptent la même population.
		$this->assertEquals(\ReloadAction::class, $this->callExclude($this->eUserAdmin, $eCollect, ['response-'.$eResponseBetween['id']]), 'la réponse arrivée entre la fin et le gel s\'exclut');

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertEquals([4, 4], [$eCollect['answered'], $eCollect['total']], 'et le décompte ne bouge toujours pas');

	}

	private function getFrozenPrice(Collect $eCollect, Quotation $eQuotation): ?array {

		// `TRUE` lit aussi les extrêmes sans écrêtage, chargés sur demande seulement.
		$cQuotation = CollectPriceLib::getByCollect($eCollect, TRUE);

		if($cQuotation->offsetExists($eQuotation['id']) === FALSE) {
			return NULL;
		}

		$result = $cQuotation[$eQuotation['id']]['resultPrivate'];

		return array_map(fn($value) => is_int($value) ? $value : (float)$value, array_intersect_key($result, array_flip(['n', 'price', 'median', 'min', 'max', 'lowest', 'highest'])));

	}

}
?>