<?php
namespace structure;

/**
 * La météo du groupe Bureau du menu et le cache qui le nourrit (`WeatherLib`).
 *
 * Aucun appel réseau. Chaque méthode verrouille `\util\CurlLib`, qui lève avant toute requête : un
 * test qui atteindrait Open-Meteo échoue au lieu d'appeler. La clé posée est factice, et le cron est
 * éprouvé par un `fetcher` remplacé. La prévision du décor est écrite dans la forme de la réponse
 * d'Open-Meteo puis lue par `parse()`, pour que le cache éprouvé soit celui que le vrai client écrit.
 *
 * Les clés écrites dans Redis sont celles des cases du décor, F6 étant posée à Tallende comme la 7 :
 * chaque méthode rend en sortant, qu'elle réussisse ou non, ce qu'elle y a trouvé, la prévision réelle
 * que l'accueil de la 7 lit en dev comme l'absence. La clé d'abonnement, le `fetcher` et le verrou sont
 * rendus à leur état d'avant de la même façon.
 *
 * Deux structures du décor : F6, posée à Tallende (`[3.13, 45.67]`), et F1, sans position. Le membre qui
 * choisit un modèle n'est pas lu en base : `getByStructure()` ne lit de lui que son identifiant et son
 * choix, que les cas lui donnent.
 *
 * Lancement : dev/test package=structure file=DashboardWeather
 */
class DashboardWeatherTest extends \Test {

	/** La case de Tallende : 3.13 / 0.02 = 156.5, arrondi à 157, soit 3.14 ; 45.67 / 0.02 = 2283.5, soit 45.68 */
	const string KEY = 'weather-v2-icon-3.14-45.68';

	/** La case voisine à l'ouest, à 0,02° : `%.2f` les distingue. */
	const string KEY_WEST = 'weather-v2-icon-3.12-45.68';

	/** La case de Tallende sans modèle, comme `getCells()` la range. */
	const string CELL = '3.14-45.68';

	const string CELL_WEST = '3.12-45.68';

	public function testCellRoundsBothAxesInLongitudeLatitudeOrder(): void {

		$this->assertEquals([3.14, 45.68], WeatherLib::getCell([3.13, 45.67]));
		$this->assertEquals(self::KEY, WeatherLib::getKey(WeatherLib::getCell([3.13, 45.67]), Member::ICON));
		$this->assertEquals(self::KEY, WeatherLib::getKey(WeatherLib::getCell([3.135, 45.675]), Member::ICON), 'une voisine à quelques centaines de mètres lit la même clé');
		$this->assertEquals(self::KEY_WEST, WeatherLib::getKey(WeatherLib::getCell([3.11, 45.67]), Member::ICON), 'à un kilomètre et demi à l\'ouest, la case d\'à côté');

	}

	/** Une clé par modèle, et celle d'ICON garde le nom qu'elle portait quand il était le seul. */
	public function testEachModelHasItsKey(): void {

		$keys = array_map(fn(string $model) => WeatherLib::getKey([3.14, 45.68], $model), WeatherLib::MODELS);

		$this->assertEquals(['weather-v2-icon-3.14-45.68', 'weather-v2-meteofrance-3.14-45.68', 'weather-v2-ukmo-3.14-45.68', 'weather-v2-ecmwf-3.14-45.68'], $keys);

	}

	public function testWithoutPlaceTheBlockSaysNothing(): void {

		$this->withOpenMeteoKey(function() {
			$this->assertEquals(NULL, WeatherLib::getByStructure($this->getStructure(FixtureLib::F1)));
		});

	}

	/**
	 * La prévision a été lue à 5 h, il est 8 h 30 : `now` est l'heure de 8 h prise dans les heures, et
	 * ce qui précède ne se montre plus.
	 */
	public function testTheForecastStartsAtTheCurrentHour(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-04'), WeatherLib::TIMEOUT);

			$values = WeatherLib::getByStructure($this->getStructure(FixtureLib::F6));

			$this->assertEquals('2026-10-05 08:00', $values['now']['time']);
			$this->assertEquals('Tallende', $values['place']);
			$this->assertEquals(['2026-10-05 06:00', '2026-10-05 20:00'], [$values['band'][0]['time'], $values['band'][7]['time']], 'la bande garde le matin du jour');
			$this->assertEquals(count(WeatherLib::BAND), count($values['band']));
			$this->assertEquals('2026-10-05', $values['days'][0]['date'], 'la veille ne se montre plus');
			$this->assertEquals(WeatherLib::DAYS, count($values['days']));
			$this->assertEquals(['2026-10-05', '2026-10-06'], [$values['today'], $values['tomorrow']]);

			$this->assertEquals($values, DashboardLib::load('structure-weather', $this->getStructure(FixtureLib::F6)), 'le contrat du socle rend la même chose');
			$this->assertEquals(WeatherLib::SOURCE_URL, DashboardLib::getUrl('structure-weather', $this->getStructure(FixtureLib::F6), NULL));

		});

	}

	/** Passé 20 h, la bande montre le lendemain ; une heure que le cache ne porte pas manque sans la vider. */
	public function testAfterTheLastHourTheBandShowsTomorrow(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 21:10:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T07:00', '2026-10-05'), WeatherLib::TIMEOUT);

			$values = WeatherLib::getByStructure($this->getStructure(FixtureLib::F6));

			$this->assertEquals('2026-10-06 06:00', $values['band'][0]['time']);
			$this->assertEquals(count(WeatherLib::BAND), count($values['band']));

			$this->setClock('2026-10-05 08:30:00');

			$values = WeatherLib::getByStructure($this->getStructure(FixtureLib::F6));

			$this->assertEquals('2026-10-05 08:00', $values['band'][0]['time'], 'le cache commence à 7 h : 6 h manque');
			$this->assertEquals(count(WeatherLib::BAND) - 1, count($values['band']));

		});

	}

	/**
	 * La prévision commence à 5 h, donc 8 h est la quatrième heure et 10 h la sixième. Une heure sèche
	 * ne dit rien, une heure à 0,4 mm le dit, et 0,04 mm reste sous le seuil.
	 */
	public function testRainIsShownFromATenthOfAMillimetre(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05', [3 => 0.4, 5 => 0.04]), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);
			$values = WeatherLib::getByStructure($eStructure);

			$this->assertEquals([NULL, 0.4, NULL], [$values['band'][0]['mm'], $values['band'][1]['mm'], $values['band'][2]['mm']], '6 h sèche, 8 h à 0,4 mm, 10 h sous le seuil');
			$this->assertEquals([0.4, NULL], [$values['days'][0]['mm'], $values['days'][1]['mm']], 'la somme des heures du jour, 0,44 arrondi au dixième, puis un jour sec');

		});

	}

	/**
	 * Une rafale passe au rouge strictement au-dessus de `GUST_DANGER`, jugée sur l'entier affiché : 70,4 km/h
	 * s'écrit 70 et reste atténuée, 70,6 s'écrit 71.
	 */
	public function testAGustAboveTheThresholdIsDangerous(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			$forecast = $this->getForecast('2026-10-05T05:00', '2026-10-05');
			$forecast['hours'][3]['gust'] = 70.4;
			$forecast['hours'][5]['gust'] = 70.6;
			$forecast['days'][0]['gust'] = 70.6;

			\Cache::redis()->set(self::KEY, $forecast, WeatherLib::TIMEOUT);

			$values = WeatherLib::getByStructure($this->getStructure(FixtureLib::F6));

			$this->assertEquals([FALSE, FALSE, TRUE], [$values['band'][0]['gustDanger'], $values['band'][1]['gustDanger'], $values['band'][2]['gustDanger']], '25, 70,4 puis 70,6 km/h');
			$this->assertEquals([TRUE, FALSE], [$values['days'][0]['gustDanger'], $values['days'][1]['gustDanger']], 'le jour à 70,6 km/h, puis un jour à 25');

		});

	}

	/** Une prévision qui ne couvre pas l'heure en cours n'a rien à dire, et une clé absente non plus. */
	public function testAStaleOrMissingForecastSaysNothing(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-08 08:30:00');

			$this->assertEquals(NULL, WeatherLib::getByStructure($this->getStructure(FixtureLib::F6)), 'aucune clé');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-04'), WeatherLib::TIMEOUT);

			$this->assertEquals(NULL, WeatherLib::getByStructure($this->getStructure(FixtureLib::F6)), 'les 48 heures sont passées');

			// Le cas que seule la garde sur la première heure attrape : la liste filtrée n'est pas vide,
			// mais elle commence à 5 h quand il est 3 h 30, et 5 h n'est pas « maintenant ».
			$this->setClock('2026-10-05 03:30:00');

			$this->assertEquals(NULL, WeatherLib::getByStructure($this->getStructure(FixtureLib::F6)), 'la prévision ne couvre pas encore l\'heure en cours');

		});

	}

	/**
	 * La météo est seule dans le groupe Bureau du menu : sans prévision le menu ne porte rien, sans série
	 * non plus, avec une prévision il ne porte qu'elle.
	 */
	public function testTheMenuCarriesTheWeatherAlone(): void {

		$cUser = MemberLib::getUsersByStructure($this->getStructure(FixtureLib::F6));

		if($this->assertTrue($cUser->notEmpty(), 'F6 a une équipe') === FALSE) {
			return;
		}

		// Le poste ne montre une pièce qu'au membre qui a le droit de la lire, et aucune session n'en
		// met un en ligne en ligne de commande.
		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($cUser->first());

		try {

			$this->withOpenMeteoKey(function() {

				$this->setClock('2026-10-05 08:30:00');

				$eStructure = $this->getStructure(FixtureLib::F6);

				$this->assertEquals([], \dashboard\DashboardLib::loadHome($eStructure), 'aucune prévision, rien au menu');

				\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);

				// La porte de saison (L128) se pose à la main : F6 n'a pas de série, et la météo ne paraît
				// que chez qui planifie.
				$seasonPlanned = new \ReflectionProperty(\structure\Structure::class, 'seasonPlanned');

				$seasonPlanned->setValue(NULL, [$eStructure['id'] => FALSE]);

				$this->assertEquals([], \dashboard\DashboardLib::loadHome($eStructure), 'sans série depuis l\'an passé, rien au menu');

				$seasonPlanned->setValue(NULL, [$eStructure['id'] => TRUE]);

				$home = \dashboard\DashboardLib::loadHome($eStructure);

				$this->assertEquals([\dashboard\DashboardSetting::WEATHER], array_keys($home), 'la météo, et rien d\'autre');
				$this->assertEquals(['structure-weather'], array_keys($home[\dashboard\DashboardSetting::WEATHER]));

				$seasonPlanned->setValue(NULL, []);

			});

		} finally {

			\user\ConnectionLib::setOnline($eUserOnline);

		}

	}

	/** Sans clé d'abonnement, rien ne se montre, même avec une prévision en cache, et le cron n'appelle rien. */
	public function testWithoutKeyNothingIsShownNorCalled(): void {

		$this->withOpenMeteoKey(function() {

			StructureSetting::$openMeteoKey = NULL;

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-04'), WeatherLib::TIMEOUT);

			$this->assertEquals(NULL, WeatherLib::getByStructure($this->getStructure(FixtureLib::F6)));

			// Le réseau est verrouillé : un appel lèverait ici au lieu de rendre 0.
			$this->assertEquals(0, WeatherLib::refresh([self::CELL => [3.14, 45.68]]));

		});

	}

	/** Avec la clé et sans `fetcher`, le cron appelle le point d'accès des abonnés, que le verrou arrête. */
	public function testWithKeyTheCronCallsTheCustomerApi(): void {

		$this->withOpenMeteoKey(function() {

			try {
				WeatherLib::refresh([self::CELL => [3.14, 45.68]]);
				$this->assertFail('le cron aurait dû appeler Open-Meteo');
			} catch(\Exception $e) {
				$this->assertEquals('HTTP requests are locked, customer-api.open-meteo.com cannot be reached', $e->getMessage());
			}

			$this->assertFalse(\Cache::redis()->exists(self::KEY));

		});

	}

	public function testQueryCarriesEveryCellAndTheKey(): void {

		$this->withOpenMeteoKey(function() {

			$query = WeatherLib::getQuery([self::CELL => [3.14, 45.68], self::CELL_WEST => [3.12, 45.68]], Member::ICON);

			$this->assertEquals('45.68,45.68', $query['latitude']);
			$this->assertEquals('3.14,3.12', $query['longitude'], 'la longitude dans le même ordre que la latitude');
			$this->assertEquals('dwd_icon_seamless', $query['models'], 'ICON demandé, pas le choix automatique');
			$this->assertTrue(str_contains($query['hourly'], ',precipitation,') and str_contains($query['hourly'], ',wind_gusts_10m,') and str_ends_with($query['hourly'], ',is_day'), 'les millimètres, les rafales et la nuit des heures');
			$this->assertEquals(11, count(explode(',', $query['hourly'])) + count(explode(',', $query['daily'])), 'onze variables, 1,1 appel facturé par position');
			$this->assertEquals('test', $query['apikey']);
			$this->assertEquals(WeatherLib::DAYS + 1, $query['forecast_days'], 'un jour de marge pour le cache');
			$this->assertEquals(date_default_timezone_get(), $query['timezone'], 'le fuseau de \Clock');

			$models = array_map(fn(string $model) => WeatherLib::getQuery([self::CELL => [3.14, 45.68]], $model)['models'], WeatherLib::MODELS);

			$this->assertEquals(['dwd_icon_seamless', 'meteofrance_seamless', 'ukmo_seamless', 'ecmwf_ifs'], $models, 'un seul modèle par requête, celui de la passe');

		});

	}

	/**
	 * La forme de Météo-France : aucun risque de pluie, et rien au-delà de sa portée. Les heures et les
	 * jours vides ne s'écrivent pas, le risque absent reste `NULL`.
	 */
	public function testParseSkipsWhatTheModelDoesNotCover(): void {

		$response = $this->getResponse('2026-10-05T05:00', '2026-10-05', 12.0);

		$response['hourly']['precipitation_probability'] = array_fill(0, 48, NULL);
		$response['daily']['precipitation_probability_max'] = array_fill(0, 9, NULL);

		for($i = 40; $i < 48; $i++) {
			$response['hourly']['temperature_2m'][$i] = NULL;
			$response['hourly']['weather_code'][$i] = NULL;
		}

		for($i = 4; $i < 9; $i++) {
			$response['daily']['temperature_2m_max'][$i] = NULL;
			$response['daily']['temperature_2m_min'][$i] = NULL;
		}

		$response['hourly']['wind_gusts_10m'] = array_fill(0, 48, NULL);

		$forecast = WeatherLib::parse([self::CELL], $response)[self::CELL];

		$this->assertEquals(40, count($forecast['hours']), 'les huit heures vides ne s\'écrivent pas');
		$this->assertEquals([NULL, NULL], [$forecast['hours'][0]['gust'], $forecast['days'][0]['gust']], 'une rafale absente reste absente');
		$this->assertEquals(4, count($forecast['days']), 'les jours sans température ne s\'écrivent pas');
		$this->assertEquals(NULL, $forecast['days'][0]['rain'], 'un risque absent reste absent');

		$response = $this->getResponse('2026-10-05T05:00', '2026-10-05', 12.0);
		$response['hourly']['is_day'][3] = NULL;

		$times = array_column(WeatherLib::parse([self::CELL], $response)[self::CELL]['hours'], 'time');

		$this->assertEquals([47, FALSE], [count($times), in_array('2026-10-05 08:00', $times)], 'une heure sans jour ni nuit ne s\'écrit pas');

	}

	/** Le membre lit le modèle qu'il a choisi, et le menu poste ce choix. */
	public function testTheChosenModelIsRead(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);
			\Cache::redis()->set(WeatherLib::getKey([3.14, 45.68], Member::METEOFRANCE), $this->getForecast('2026-10-05T05:00', '2026-10-05', temperature: 20.0, withRain: FALSE), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);
			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::METEOFRANCE]));

			$this->assertEquals([Member::METEOFRANCE, Member::METEOFRANCE, 1], [$values['model'], $values['chosen'], $values['member']]);
			$this->assertEquals(20.3, $values['now']['temperature'], 'la prévision lue est celle de Météo-France');

			$html = new DashboardUi()->render('structure-weather', $eStructure, $values);

			$this->assertTrue(str_contains($html, 'post-view-weather-model="'.Member::METEOFRANCE.'"'), 'le menu poste le choix');

		});

	}

	/**
	 * Le jour ouvert voyage sur le lien du modèle, et l'autre modèle le relit ouvert : les deux se
	 * comparent sans rouvrir le jour (L159). Fermé, le lien ne porte aucune date.
	 */
	public function testAnotherModelKeepsTheOpenDay(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);
			\Cache::redis()->set(WeatherLib::getKey([3.14, 45.68], Member::METEOFRANCE), $this->getForecast('2026-10-05T05:00', '2026-10-05', temperature: 20.0, withRain: FALSE), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);

			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]), '2026-10-06');
			$html = new DashboardUi()->render('structure-weather', $eStructure, $values);

			$this->assertTrue(str_contains($html, 'post-view-weather-model="'.Member::METEOFRANCE.'" post-date="2026-10-06"'), 'le lien du modèle porte le jour ouvert');
			$this->assertTrue(str_contains($html, 'data-carousel-key="structure-weather-'.$eStructure['id'].'-2026-10-06"'), 'le détail est rendu avec sa clé');

			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::METEOFRANCE]), '2026-10-06');

			$this->assertEquals([Member::METEOFRANCE, '2026-10-06'], [$values['model'], $values['day']['date']], 'l\'autre modèle relit le même jour');

			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]));
			$html = new DashboardUi()->render('structure-weather', $eStructure, $values);

			$this->assertFalse(str_contains($html, 'post-date='), 'aucun jour ouvert, aucune date');

		});

	}

	/**
	 * Un modèle choisi qui manque se replie sur ICON. Un visiteur de l'équipe lit ICON sans menu.
	 */
	public function testAMissingModelFallsBackToIcon(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);
			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::UKMO]));

			$this->assertEquals([Member::ICON, Member::UKMO], [$values['model'], $values['chosen']], 'ICON lu, UKMO toujours choisi');

			$html = new DashboardUi()->render('structure-weather', $eStructure, $values);

			$this->assertTrue(str_contains($html, 'post-view-weather-model="'.Member::UKMO.'"'), 'le menu poste le choix');

			// Il ne manque qu'à cette heure-ci : Météo-France ne couvre que les 4 premières heures.
			\Cache::redis()->set(WeatherLib::getKey([3.14, 45.68], Member::METEOFRANCE), $this->getForecast('2026-10-05T01:00', '2026-10-05', hours: 4), WeatherLib::TIMEOUT);

			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::METEOFRANCE]));

			$this->assertEquals(Member::ICON, $values['model'], 'un modèle qui ne couvre pas l\'heure se replie');

			// Ni à un modèle qui porte l'heure et aujourd'hui sans demain, le menu dessinant les deux jours.
			\Cache::redis()->set(WeatherLib::getKey([3.14, 45.68], Member::METEOFRANCE), $this->getForecast('2026-10-05T05:00', '2026-10-05', days: 1), WeatherLib::TIMEOUT);

			$values = WeatherLib::getByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::METEOFRANCE]));

			$this->assertEquals(Member::ICON, $values['model'], 'un modèle qui ne porte pas demain se replie');

			$values = WeatherLib::getByStructure($eStructure);

			$this->assertEquals([Member::ICON, NULL], [$values['model'], $values['member']]);

			$html = new DashboardUi()->render('structure-weather', $eStructure, $values);

			$this->assertFalse(str_contains($html, 'doUpdateWeatherModel'), 'un visiteur sans ligne de membre n\'a pas de menu');

		});

	}

	/** Le choix passe par `build()`, qui refuse un modèle hors de l'enum. */
	public function testBuildRefusesAnUnknownModel(): void {

		$fw = new \FailWatch();

		$eMember = new Member();
		$eMember->build(['viewWeatherModel'], ['viewWeatherModel' => 'gfs']);

		$this->assertTrue($fw->has('Member::viewWeatherModel.check'), 'un modèle inconnu passe');

		$fw = new \FailWatch();

		$eMember->build(['viewWeatherModel'], ['viewWeatherModel' => Member::ECMWF]);

		$this->assertTrue($fw->ok());
		$this->assertEquals(Member::ECMWF, $eMember['viewWeatherModel']);

	}

	/** Open-Meteo rend une liste pour plusieurs positions, un objet seul pour une seule. */
	public function testParseFollowsTheOrderOfTheRequest(): void {

		$east = $this->getResponse('2026-10-05T05:00', '2026-10-05', 12.0, [0 => 1.25, 3 => 3.0, 20 => 2.0]);
		$east['hourly']['wind_gusts_10m'][2] = 41.0;
		$east['hourly']['wind_gusts_10m'][30] = 50.0;

		$west = $this->getResponse('2026-10-05T05:00', '2026-10-05', 7.0);

		$forecasts = WeatherLib::parse([self::KEY, self::KEY_WEST], [$east, $west]);

		$this->assertEquals([self::KEY, self::KEY_WEST], array_keys($forecasts));
		$this->assertEquals(12.0, $forecasts[self::KEY]['hours'][0]['temperature']);
		$this->assertEquals(7.0, $forecasts[self::KEY_WEST]['hours'][0]['temperature']);
		$this->assertEquals('2026-10-05 05:00', $forecasts[self::KEY]['hours'][0]['time']);
		$this->assertEquals(['date' => '2026-10-05', 'min' => 6.0, 'max' => 16.0, 'code' => 3, 'rain' => 40, 'mm' => 4.25, 'gust' => 41.0], $forecasts[self::KEY]['days'][0], 'les millimètres et la rafale du jour tirés de ses heures, 5 h à 23 h');
		$this->assertEquals([2.0, 50.0], [$forecasts[self::KEY]['days'][1]['mm'], $forecasts[self::KEY]['days'][1]['gust']], 'le lendemain ne compte que les siennes');
		$this->assertEquals(41.0, $forecasts[self::KEY]['hours'][2]['gust']);

		$forecasts = WeatherLib::parse([self::KEY_WEST], $west);

		$this->assertEquals([self::KEY_WEST], array_keys($forecasts));
		$this->assertEquals(7.0, $forecasts[self::KEY_WEST]['hours'][0]['temperature']);

	}

	/**
	 * Demain s'ouvre en quatre moments de six heures, dans le modèle du bloc, et seul après aujourd'hui
	 * (L186). La prévision du décor court du 5 à 5 h au 7 à 4 h : le 6 a ses quatre moments, le 7 n'a que
	 * sa nuit. La nuit se lit donc l'horloge avancée d'un jour, et le jour sans heure sur une prévision
	 * qui s'arrête le 5 à 23 h.
	 */
	public function testTomorrowOpensByMoment(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);

			$getDay = fn(string $date) => WeatherLib::getByStructure($eStructure, date: $date)['day'];

			$day = $getDay('2026-10-06');

			$this->assertEquals(WeatherLib::MOMENTS, array_keys($day['moments']));
			$this->assertEquals([6, 7, 8, 9, 10, 11], array_column($day['moments'][6], 'hour'), 'le matin, de 6 h à 11 h');
			$this->assertEquals(25.0, $day['moments'][6][0]['gust']);
			$this->assertEquals([FALSE, TRUE], [$day['moments'][6][0]['day'], $day['moments'][6][1]['day']], 'la nuit finit à 7 h');

			$this->assertEquals(6, $getDay('2026-10-05')['moment'], 'le moment ouvre aujourd\'hui');

			$today = $getDay('2026-10-05');

			$this->assertEquals([8, 9, 10, 11], array_column($today['moments'][6], 'hour'), 'aujourd\'hui commence à l\'heure qu\'il est');
			$this->assertEquals([6, 12, 18, 24, 30], array_keys($today['moments']), 'puis passe au lendemain, ses moments comptés depuis minuit d\'aujourd\'hui');
			$this->assertEquals([6, 7], array_column($today['moments'][30], 'hour'), 'et s\'arrête à la même heure le lendemain');
			$this->assertEquals(24, array_sum(array_map(count(...), $today['moments'])), 'vingt-quatre heures');
			$this->assertEquals('2026-10-06', $today['next']);
			$this->assertEquals(NULL, $day['next'], 'demain ne passe pas au jour suivant');

			$this->setClock('2026-10-05 20:00:00');

			$evening = $getDay('2026-10-05');

			$this->assertEquals([18, 24, 30, 36, 42], array_keys($evening['moments']), 'à 20 h, le soir, puis les quatre moments du lendemain');
			$this->assertEquals([[20, 21, 22, 23], [18, 19]], [array_column($evening['moments'][18], 'hour'), array_column($evening['moments'][42], 'hour')], 'le soir d\'aujourd\'hui et celui du lendemain se partagent ses heures');
			$this->assertEquals(18, $evening['moment']);

			$this->setClock('2026-10-05 00:00:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T00:00', '2026-10-05'), WeatherLib::TIMEOUT);

			$midnight = $getDay('2026-10-05');

			$this->assertEquals([WeatherLib::MOMENTS, NULL], [array_keys($midnight['moments']), $midnight['next']], 'à minuit, la journée entière, sans lendemain');

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05'), WeatherLib::TIMEOUT);

			$this->assertEquals(NULL, $getDay('2026-10-07'), 'ni après-demain, qui a pourtant des heures');
			$this->assertEquals(NULL, $getDay('demain'));
			$this->assertEquals(NULL, $getDay(''), 'aucun jour ouvert');

			$this->setClock('2026-10-06 08:30:00');

			$night = $getDay('2026-10-07');

			$this->assertEquals([0], array_keys($night['moments']), 'un moment sans heure manque');
			$this->assertEquals(5, count($night['moments'][0]), 'la nuit s\'arrête à la dernière heure prévue');

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T05:00', '2026-10-05', hours: 19), WeatherLib::TIMEOUT);

			$this->assertEquals(NULL, $getDay('2026-10-06'), 'un jour sans heure');

		});

	}

	/**
	 * ECMWF seul est demandé sur toute la page, un jour de marge compris, sous les deux semaines au-delà
	 * desquelles l'appel compte au prorata (L163, horizon H13).
	 */
	public function testOnlyEcmwfIsAskedForThePage(): void {

		$this->withOpenMeteoKey(function() {

			$days = array_map(fn(string $model) => WeatherLib::getQuery([self::CELL => [3.14, 45.68]], $model)['forecast_days'], WeatherLib::MODELS);

			$this->assertEquals([8, 8, 8, 14], $days);
			$this->assertTrue(max($days) <= 14);

		});

	}

	/**
	 * La page lit le modèle choisi tant qu'il porte des jours, puis ECMWF jusqu'au treizième (L163,
	 * R1). Chaque jour dit d'où il vient, et le détail du jour ouvert se lit dans les heures de ce modèle.
	 */
	public function testThePageRelaysOnEcmwf(): void {

		$this->withOpenMeteoKey(function() {

			$this->setClock('2026-10-05 08:30:00');

			\Cache::redis()->set(self::KEY, $this->getForecast('2026-10-05T00:00', '2026-10-05', hours: 7 * 24, days: 7), WeatherLib::TIMEOUT);
			\Cache::redis()->set(WeatherLib::getKey([3.14, 45.68], Member::ECMWF), $this->getForecast('2026-10-05T00:00', '2026-10-05', temperature: 30.0, hours: 15 * 24, days: 15), WeatherLib::TIMEOUT);

			$eStructure = $this->getStructure(FixtureLib::F6);
			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]));

			$this->assertEquals(WeatherLib::PAGE_DAYS, count($values['days']));
			$this->assertEquals(array_merge(array_fill(0, 7, Member::ICON), array_fill(0, 6, Member::ECMWF)), array_column($values['days'], 'model'), 'ICON tant qu\'il porte des jours, ECMWF ensuite');
			$this->assertEquals(['2026-10-05', '2026-10-17'], [$values['days'][0]['date'], $values['days'][12]['date']], 'treize jours qui se suivent, aujourd\'hui compris');
			$this->assertEquals([Member::ICON, '2026-10-05'], [$values['model'], $values['day']['date']], 'sans jour demandé, aujourd\'hui s\'ouvre');

			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]), '2026-10-14');

			$this->assertEquals(['2026-10-14', 6], [$values['day']['date'], $values['day']['moment']], 'un autre jour s\'ouvre sur le matin');
			$this->assertEquals(30.0 + (9 * 24 + 6) / 10, $values['day']['moments'][6][0]['temperature'], 'le matin du dixième jour se lit dans les heures d\'ECMWF');

			$this->setClock('2026-10-05 21:10:00');

			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]));

			$this->assertEquals(18, $values['day']['moment'], 'aujourd\'hui s\'ouvre sur le moment de l\'heure qu\'il est, pas sur un matin passé');

			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]), '2026-10-30');

			$this->assertEquals('2026-10-05', $values['day']['date'], 'une date hors de la page ouvre aujourd\'hui');

			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ECMWF]));

			$this->assertEquals(array_fill(0, 13, Member::ECMWF), array_column($values['days'], 'model'), 'ECMWF choisi porte toute la page');

			\Cache::redis()->delete(WeatherLib::getKey([3.14, 45.68], Member::ECMWF));

			$values = WeatherLib::getPeriodByStructure($eStructure, new Member(['id' => 1, 'viewWeatherModel' => Member::ICON]));

			$this->assertEquals(7, count($values['days']), 'sans ECMWF, la page s\'arrête au dernier jour d\'ICON');

		});

	}

	/** Le cron demande chaque modèle à son tour, ICON d'abord, et n'écrit que ce que la source rend. */
	public function testRefreshWritesWhatTheFetcherReturns(): void {

		$cells = [self::CELL => [3.14, 45.68], self::CELL_WEST => [3.12, 45.68]];

		$this->withOpenMeteoKey(function() use ($cells) {

			$received = [];

			WeatherLib::setFetcher(function(array $batch, string $model) use (&$received) {
				$received[$model] = $batch;
				return [
					self::CELL => $this->getForecast('2026-10-05T05:00', '2026-10-04'),
					self::CELL_WEST => $this->getForecast('2026-10-05T05:00', '2026-10-04')
				];
			});

			$this->assertEquals(8, WeatherLib::refresh($cells), 'deux cases rendues par modèle, huit écrites');
			$this->assertEquals(WeatherLib::MODELS, array_keys($received), 'chaque modèle, ICON d\'abord');
			$this->assertEquals($cells, $received[Member::ICON], 'les cases partent avec leur clé');

			foreach(WeatherLib::MODELS as $model) {
				$this->assertTrue(\Cache::redis()->exists(WeatherLib::getKey([3.14, 45.68], $model)), 'la case de Tallende manque pour '.$model);
				$this->assertTrue(\Cache::redis()->exists(WeatherLib::getKey([3.12, 45.68], $model)), 'la case voisine manque pour '.$model);
			}

		});

	}

	/** La lecture du parc, en lecture seule : la case de F6 y est, et rien n'en est écrit. */
	public function testCellsCoverEveryPosition(): void {

		$cells = WeatherLib::getCells();

		$this->assertTrue(array_key_exists(self::CELL, $cells));
		$this->assertEquals([3.14, 45.68], $cells[self::CELL], 'longitude d\'abord, pas la latitude que `ST_X()` rendrait');

	}

	/**
	 * Pose une clé factice et verrouille le réseau le temps de `$callback`, puis rend la clé, le
	 * `fetcher`, le verrou et les clés de cache des deux cases du décor, pour chaque modèle, à leur état
	 * d'avant, chaque méthode partant de cases vides. Une prévision trouvée
	 * repart avec la durée de vie pleine : sa durée restante n'est pas lue, et six heures de plus en dev
	 * ne trompent personne.
	 */
	private function withOpenMeteoKey(\Closure $callback): void {

		$key = StructureSetting::$openMeteoKey;
		$found = [];

		foreach(WeatherLib::MODELS as $model) {
			foreach([[3.14, 45.68], [3.12, 45.68]] as $cell) {
				$cacheKey = WeatherLib::getKey($cell, $model);
				$found[$cacheKey] = \Cache::redis()->get($cacheKey);
			}
		}

		foreach(array_keys($found) as $cacheKey) {
			\Cache::redis()->delete($cacheKey);
		}

		StructureSetting::$openMeteoKey = 'test';
		\util\CurlLib::setLocked(TRUE);

		try {
			$callback();
		} finally {
			StructureSetting::$openMeteoKey = $key;
			WeatherLib::setFetcher(NULL);
			\util\CurlLib::setLocked(FALSE);
			foreach($found as $cacheKey => $forecast) {

				if(is_array($forecast)) {
					\Cache::redis()->set($cacheKey, $forecast, WeatherLib::TIMEOUT);
				} else {
					\Cache::redis()->delete($cacheKey);
				}

			}
		}

	}

	private function getStructure(int $structure): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($structure)
			->get();

	}

	/**
	 * La prévision d'une case telle que le cron l'écrit, lue depuis une réponse d'Open-Meteo. Sans
	 * `$withRain`, la réponse n'a aucun risque de pluie, comme celle de Météo-France.
	 */
	private function getForecast(string $hour, string $day, array $rain = [], float $temperature = 10.0, bool $withRain = TRUE, int $hours = 48, int $days = 9): array {

		$response = $this->getResponse($hour, $day, $temperature, $rain, $hours, $days);

		if($withRain === FALSE) {
			$response['hourly']['precipitation_probability'] = array_fill(0, $hours, NULL);
			$response['daily']['precipitation_probability_max'] = array_fill(0, $days, NULL);
		}

		return WeatherLib::parse([self::CELL], $response)[self::CELL];

	}

	/**
	 * Une position de la réponse d'Open-Meteo, dans sa forme documentée : `$hours` heures à partir de `$hour`
	 * et `$days` jours à partir de `$day`, en colonnes parallèles. Les heures sont sèches sauf celles que `$rain`
	 * mouille, par rang, la rafale y est de 25 km/h, et il fait jour de 7 h à 18 h.
	 */
	private function getResponse(string $hour, string $day, float $temperature, array $rain = [], int $hours = 48, int $days = 9): array {

		$hourly = ['time' => [], 'temperature_2m' => [], 'weather_code' => [], 'precipitation_probability' => [], 'precipitation' => [], 'wind_speed_10m' => [], 'wind_gusts_10m' => [], 'is_day' => []];

		for($i = 0; $i < $hours; $i++) {
			$at = strtotime($hour.' + '.$i.' hours');
			$hourly['time'][] = date('Y-m-d\TH:00', $at);
			$hourly['temperature_2m'][] = $temperature + $i / 10;
			$hourly['weather_code'][] = 3;
			$hourly['precipitation_probability'][] = 20;
			$hourly['precipitation'][] = $rain[$i] ?? 0.0;
			$hourly['wind_speed_10m'][] = 12.0;
			$hourly['wind_gusts_10m'][] = 25.0;
			$hourly['is_day'][] = (int)(date('G', $at) >= 7 and date('G', $at) < 19);
		}

		$daily = ['time' => [], 'weather_code' => [], 'temperature_2m_max' => [], 'temperature_2m_min' => [], 'precipitation_probability_max' => []];

		for($i = 0; $i < $days; $i++) {
			$daily['time'][] = date('Y-m-d', strtotime($day.' + '.$i.' days'));
			$daily['weather_code'][] = 3;
			$daily['temperature_2m_max'][] = 16.0;
			$daily['temperature_2m_min'][] = 6.0;
			$daily['precipitation_probability_max'][] = 40;
		}

		return ['latitude' => 45.75, 'longitude' => 3.25, 'timezone' => 'Europe/Paris', 'hourly' => $hourly, 'daily' => $daily];

	}

}
?>
