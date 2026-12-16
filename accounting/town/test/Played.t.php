<?php
namespace town;

/**
 * Les mois joués (`TownPlayed`) : à x1,5 et x2, seul le calendrier accélère. Un véhicule, une personne et une pièce gardent
 * leur allure de x1 et jouent une partie des mois, sans sauter ni se téléporter ; x1 n'en change rien, et un saut (frise, mois,
 * adresse) rend l'état de x1. Joué sous node sur les fichiers servis, le bourg monté par `TownScene.draw()` sur un exercice écrit
 * ici, en mémoire : douze zones aux planches récoltées en relais, et les huit équipements d'un exercice réel.
 *
 * Lancement : dev/test package=town file=Played
 */
class PlayedTest extends \Test {

	private static ?array $result = NULL;

	private function read(): array {

		if(self::$result === NULL) {

			self::$result = \scene\NodeTest::run($this, strtr(self::SCRIPT, [
				'__DIRECTORY__' => json_encode(LIME_DIRECTORY),
				'__BALANCES__' => json_encode(TownSetting::BALANCES)
			]), 'ce test joue le bourg aux trois vitesses');

		}

		return self::$result;

	}

	/**
	 * x1 lit l'instant du calendrier, en lecture comme forcé : rien n'y change, à plus forte raison le contrat des pousseurs.
	 */
	public function testX1KeepsCalendar(): void {

		$result = $this->read();

		if($this->assertDecorPresent($result !== [], 'le bourg se joue sous node') === FALSE) {
			return;
		}

		$this->assertTrue($result['reading']['aligned'], 'à x1, la lecture ne quitte jamais l\'instant du calendrier');
		$this->assertTrue($result['reading']['past'] >= 29, 'la lecture à x1 a duré, jusqu\'à '.$result['reading']['past'].' s');
		$this->assertEquals([], $result['reading']['far'], 'à x1, chaque véhicule et chaque personne se tient à sa place de l\'instant du calendrier');
		$this->assertTrue(abs($result['studied']['reference']['end'] - $result['studied']['reference']['wall']) < .1, 'x1 dure son exercice et sa clôture, sans attendre personne');

	}

	/**
	 * Une vitesse plus haute ne donne d'allure à personne, et ne fait sauter personne. Ceux que x1 fait passer d'une place à l'autre
	 * sont comptés à x1 : aucune vitesse n'en ajoute.
	 */
	public function testNobodyRunsOrJumps(): void {

		$result = $this->read();

		foreach(['studied', 'studiedPallet'] as $name) {

			$this->assertEquals([], $result[$name]['x2']['jumps'], $name.', x2 : aucun mobile ne dépasse son allure de x1 ni ne saute');
			$this->assertEquals([], $result[$name]['x15']['jumps'], $name.', x1,5 : aucun mobile ne dépasse son allure de x1 ni ne saute');

			foreach(['x2', 'x15'] as $run) {
				$this->assertTrue($result[$name][$run]['skips'] > 0, $name.', '.$run.' : des mois sont sautés, '.$result[$name][$run]['skips'].' fois');
				$this->assertEquals(0, $result[$name][$run]['skipsChanged'], $name.', '.$run.' : un saut de mois garde la place, le cap, le geste et ce que chacun porte');
			}

			foreach($result[$name]['returns'] as ['factor' => $factor, 'change' => $change, 'jumps' => $jumps]) {
				$this->assertEquals([], $jumps, $name.', x'.$factor.' puis x1 à '.$change.' s : aucun mobile ne saute');
			}

		}

	}

	/**
	 * L'étal dessiné, au compte et non à la place de ses caisses : à x1,5 et x2, il monte aussi haut qu'à x1 à chaque sortie de x1
	 * jouée, de 0 à 80 s, ses caisses paraissent une à une, chacune juste après une pose du second vendeur lue à l'horloge
	 * du marché, qui est celle de celui qui charge (`TownPlayed.build()`), et non au calendrier, et il finit l'année au même
	 * compte, comme le tas. x1 n'en change rien. Une montée ne se rejoue pas, ni pour une lecture qui quitte x1 juste après
	 * une pose, ni après un saut en arrière. Ce test ne juge pas la place des caisses.
	 */
	public function testStallIsStockedAtEverySpeed(): void {

		$result = $this->read();

		foreach(['studied', 'studiedPallet'] as $name) {

			$stall = $result['stall'][$name];
			$reference = $stall['reference'];

			$this->assertTrue($reference['most'] > 1, $name.' : x1 garnit l\'étal de plusieurs caisses, '.$reference['most']);
			$this->assertEquals(0, $reference['changed'], $name.', x1 : l\'étal montre le compte de son instant, à chaque image');
			$this->assertEquals(1, $reference['rise'], $name.', x1 : chaque pose du second vendeur monte l\'étal d\'une caisse');
			$this->assertEquals(0, $reference['strays'], $name.', x1 : l\'étal ne monte que juste après une pose');

			foreach($stall['runs'] as ['factor' => $factor, 'leave' => $leave, 'most' => $most, 'end' => $end, 'pile' => $pile, 'rise' => $rise, 'strays' => $strays]) {

				$label = $name.', x'.$factor.' depuis '.$leave.' s';

				$this->assertEquals($reference['most'], $most, $label.' : l\'étal monte aussi haut qu\'à x1');
				$this->assertEquals($reference['end'], $end, $label.' : l\'étal finit l\'année au compte de x1');
				$this->assertEquals($reference['pile'], $pile, $label.' : le tas finit l\'année au compte de x1');
				$this->assertEquals(1, $rise, $label.' : les caisses paraissent une à une');
				$this->assertEquals(0, $strays, $label.' : l\'étal ne monte que juste après une pose, à l\'horloge de celui qui charge');

			}

			$this->assertEquals(0, $stall['left']['rises'], $name.' : l\'étal déjà vu garni à x1 ne remonte pas quand la lecture en sort');
			$this->assertEquals(0, $stall['back']['rises'], $name.' : un saut en arrière juste après une pose ne rejoue pas la montée');
			$this->assertEquals($stall['back']['expected'], $stall['back']['shown'], $name.' : un saut donne le compte de x1 à cet instant');

		}

	}

	/**
	 * Le mois que joue chaque groupe ne dépend pas du pas d'image, à x1,5 comme à x2, depuis un début de mois comme juste avant :
	 * la frise pose 1e-6 sous le bord. Une vitesse changée en route garde le calendrier, une pause ne déplace aucun instant,
	 * et x1 reste à l'instant de l'image.
	 */
	public function testMonthsDoNotDependOnFrames(): void {

		$result = $this->read();

		foreach($result['months'] as ['name' => $name, 'factor' => $factor, 'start' => $start, 'results' => $results]) {

			$label = $name.', x'.$factor.' depuis '.$start.' s';

			$this->assertEquals(9, count($results), $label.' : les neuf pas sont joués');
			$this->assertEquals(1, count(array_unique($results)), $label.' : un seul résultat à tous les pas, '.json_encode(array_count_values($results)));

		}

		foreach($result['edges'] as ['label' => $label, 'passages' => $passages, 'gap' => $gap, 'ahead' => $ahead, 'atX1' => $atX1, 'past' => $past]) {

			$this->assertTrue($passages > 0, $label.' : des mois se choisissent');
			$this->assertTrue($gap < .101, $label.' : le mois se choisit à moins d\'une image du calendrier, 0,1 s à x2, écart de '.$gap.' s');
			$this->assertTrue($ahead < .000001, $label.' : l\'instant n\'est pas après l\'image qui constate le passage, écart de '.$ahead.' s');
			$this->assertEquals(0, $atX1, $label.' : à x1, le mois se choisit à l\'instant de l\'image');
			$this->assertTrue($past <= 0, $label.' : l\'instant ne passe pas le bout du calendrier');

		}

		foreach($result['pauses'] as ['label' => $label, 'count' => $count, 'same' => $same]) {

			$this->assertTrue($count > 0, $label.' : des mois se choisissent');
			$this->assertTrue($same, $label.' : une pause au milieu d\'un mois ne déplace aucun instant');

		}

	}

	/**
	 * Un rôle qui n'a qu'un mois pour paraitre parait à x1,5 et x2, aux quatre pas et aux trois départs joués ici, ce mois fût-il de ceux
	 * que le calendrier saute : l'acheteur d'une seule sortie et l'équipement seul dans l'année.
	 */
	public function testRareRolesArePlayed(): void {

		$result = $this->read();

		foreach($result['rare'] as ['name' => $name, 'once' => $once, 'cargo' => $cargo, 'lost' => $lost]) {

			if($this->assertDecorPresent($once + $cargo > 0, $name.' : un rôle n\'a qu\'un mois') === FALSE) {
				continue;
			}

			$this->assertEquals([], $lost, $name.' : rien de ce qui n\'a qu\'un mois n\'est perdu');

		}

	}

	/**
	 * Un dû borne l'horloge à son dernier mois tant qu'aucun n'est joué. Le mois où la lecture repart ne le tient pas, on y arrive en
	 * cours. Un mois joué à x1 le tient, et une fois son dernier mois passé il ne borne plus rien.
	 */
	public function testDueHeldByOneMonth(): void {

		$result = $this->read();
		$held = $result['dueHeld'];

		$this->assertEquals(1, $held['departureMonth'], 'la lecture repart en février');
		$this->assertEquals(11, $held['departure'], 'le mois de départ ne tient pas le dû');
		$this->assertTrue($held['pastLast'], 'un dû dont le dernier mois est là ne borne plus');
		$this->assertEquals(1, $held['chosen'], 'à x1, le quai joue février');
		$this->assertTrue($held['afterX1'], 'un mois joué à x1 tient le dû');

	}

	/**
	 * Les mois d'un dû sont ceux d'une lecture dix fois plus fine.
	 */
	public function testDueMonthsAreSampledFinely(): void {

		$result = $this->read();

		$this->assertTrue($result['dueSampled']['roles'] > 0, 'des acheteurs à lire');
		$this->assertEquals([], $result['dueSampled']['wrong'], 'mêmes mois');

	}

	/**
	 * Un clic sur la fin d'un mois ne montre pas le geste de ce mois : le rôle qui a un autre mois dû montre le geste de cet autre mois, aux pas joués ici.
	 */
	public function testClickOnFirstDueMonthKeepsTheRole(): void {

		$result = $this->read();

		$this->assertTrue($result['clicked']['market'] > 0, 'un acheteur à deux mois dus');
		$this->assertEquals(2, $result['clicked']['equipments'], 'deux quais à deux mois dus');
		$this->assertEquals([], $result['clicked']['lost'], 'le rôle montre le geste de son dernier mois');

	}

	/**
	 * Le quai passe par un mois à équipement tant que son entrée coûte au plus 40 s de retard : 5 sur 8 à x2, 7 sur 8 à x1,5.
	 */
	public function testEquipments(): void {

		$result = $this->read();

		foreach(['studied', 'studiedPallet'] as $name) {
			$this->assertEquals(8, $result[$name]['x2']['cargo'], $name.' : le tracteur a huit équipements à rapporter');
			$this->assertEquals(5, $result[$name]['x2']['equipments'], $name.', x2 : on en voit arriver 5 sur 8');
			$this->assertEquals(7, $result[$name]['x15']['equipments'], $name.', x1,5 : on en voit arriver 7 sur 8');
		}

	}

	/**
	 * Les pousseurs jouent une partie du plan de x1, jamais une autre : un aller part à son instant sur leur horloge commune, ce qui
	 * ne fait se croiser aucune brouette que x1 ne croise pas, et tout pousseur qui n'est pas en route se tient à son poste. Un pousseur
	 * qui a déjà joué part sur une récolte de la saison du calendrier et rentre avant les autres. Celui qui n'a rien joué part sur une
	 * récolte d'au plus 60 s et rentre au plus 75 s après la fin de la clôture. Un pousseur reste à son poste toute l'année si aucun de
	 * ses allers ne le permet : le quatrième de cette scène, dont la traite de 175 s part quand il ne reste que 66 s, le ferait rentrer
	 * 109,2 s après la fin à x2. Ce test ne juge ni la longueur d'une marche, ni le parc, ni les images d'après la dernière lecture de `visit`.
	 */
	public function testPushersPlayNext(): void {

		$result = $this->read();
		$step = $result['step'];

		foreach(['studied', 'studiedPallet'] as $name) {

			foreach(['x2', 'x15'] as $run) {

				$played = $result[$name][$run];
				$label = $name.', '.$run;

				$this->assertTrue(count($played['departures']) > 0, $label.' : des pousseurs partent');
				$this->assertTrue(count($played['departures']) < array_sum($result[$name]['trips']), $label.' : ils ne jouent qu\'une partie des '.array_sum($result[$name]['trips']).' allers, et non '.count($played['departures']));
				$this->assertEquals(0, $played['strays'], $label.' : un pousseur qui n\'est pas en route se tient à son poste');
				$this->assertEquals(0, $played['behind'], $label.' : tous à leur poste, leur horloge a rattrapé le calendrier');

				$this->assertEquals(0, $played['offClock'], $label.' : un pousseur en route lit l\'horloge commune');

				$yearEnd = $result[$name]['reference']['yearEnd'] / ($run === 'x2' ? 2 : 1.5);

				foreach($played['departures'] as ['wall' => $wall, 'ahead' => $ahead, 'late' => $late, 'first' => $first, 'length' => $length]) {

					$this->assertTrue($ahead >= 0 and $ahead < .5 + $step, $label.' : l\'aller parti à '.$wall.' s prend sa traite à son début, et non à '.$ahead.' s');

					if($first === FALSE) {
						$this->assertTrue($late <= 20, $label.' : l\'aller parti à '.$wall.' s dit une récolte d\'au plus 20 s, et non de '.$late.' s');
						$this->assertTrue($wall + $length <= $yearEnd + 40 + .5, $label.' : l\'aller parti à '.$wall.' s rentre avant les autres, et non à '.($wall + $length).' s');
					} else {
						$this->assertTrue($late <= 60, $label.' : le premier aller parti à '.$wall.' s dit une récolte d\'au plus 60 s, et non de '.$late.' s');
					}

				}

				$this->assertTrue($played['lastWalk'] <= $played['calendarEnd'] + 75 + .5, $label.' : le dernier pousseur est rentré à '.$played['lastWalk'].' s, la clôture finie à '.$played['calendarEnd'].' s');

				// Une horloge qui saute par-dessus un aller (tous à leur poste, elle rattrape le calendrier) ne le rend pas
				foreach($played['skipped'] as ['role' => $role, 'start' => $start, 'reached' => $reached, 'over' => $over, 'late' => $late, 'ahead' => $ahead]) {
					$this->assertTrue($reached === NULL or $over > 75 or $late > 60 or $ahead >= .5, $label.' : '.$role.' reste à son poste, son aller de '.$start.' s rentrerait '.$over.' s après la fin de la clôture sur une récolte de '.$late.' s, l\'horloge passée '.$ahead.' s après son départ');
				}

			}

		}

		$this->assertEquals(array_sum(array_map(fn(int $count) => (int)($count > 0), $result['studied']['trips'])), count(array_unique(array_column($result['studied']['x15']['departures'], 'role'))), 'studied, x1,5 : chaque pousseur à qui x1 donne un aller marche');

		$refused = $result['studied']['x2']['refused'];

		$this->assertEquals(['barrowFourth'], array_values(array_unique(array_column($refused, 'role'))), 'studied, x2 : seul le quatrième reste à son poste');
		$this->assertTrue(count($refused) > 0 and abs($refused[0]['over'] - 109.2) < 1, 'studied, x2 : sa traite le ferait rentrer 109,2 s après la fin de la clôture');

		$this->assertTrue($result['going']['crossed'], 'un aller que la lecture croise à cette image part');
		$this->assertFalse($result['going']['refused'], 'un aller refusé à l\'image d\'avant ne part pas en cours de route');
		$this->assertTrue($result['going']['season'], 'un aller part sur une récolte de moins de 20 s');
		$this->assertFalse($result['going']['late'], 'un aller ne part pas sur une récolte de plus de 20 s');
		$this->assertEquals(0, $result['going']['otherBed'], 'la saison d\'un aller se lit sur sa planche, et non sur une autre');
		$this->assertTrue($result['going']['before'], 'juste avant la fin de l\'année, un aller part encore');
		$this->assertFalse($result['going']['ended'], 'le calendrier au bout, aucun aller ne part');
		$this->assertTrue($result['going']['firstLate'], 'un premier aller part sur une récolte de plus de 20 s');
		$this->assertTrue($result['going']['firstBound'], 'un premier aller part sur une récolte de moins de 60 s');
		$this->assertFalse($result['going']['firstBeyond'], 'un premier aller ne part pas sur une récolte de plus de 60 s, il resterait à son poste');
		$this->assertFalse($result['going']['firstRefused'], 'un premier aller ne part pas s\'il rentrerait plus de 75 s après la fin de la clôture');

	}

	/**
	 * La lecture qui quitte x1 à l'instant où un aller part le juge selon ce que le pousseur a joué : il ne se prend que s'il rentre à temps. Un aller
	 * déjà en route se finit, même s'il aurait été refusé à son départ. Celui qui a déjà fini un aller à x1 n'a plus droit aux bornes
	 * larges du premier, celui dont le premier aller reste à venir les garde.
	 */
	public function testLeavingX1DuringATrip(): void {

		['taken' => $taken, 'refused' => $refused, 'walking' => $walking, 'played' => $played, 'unplayed' => $unplayed] = $this->read()['leaving'];

		$this->assertEquals($taken['index'], $taken['walk'], 'à x2 depuis '.$taken['start'].' s, l\'aller qui rentre à temps part');
		$this->assertEquals(-1, $refused['walk'], 'à x2 depuis '.$refused['start'].' s, l\'aller qui ne rentrerait pas à temps reste à son poste');
		$this->assertEquals($walking['index'], $walking['walk'], 'à x2 depuis '.($walking['start'] + 1).' s, le même aller déjà en route se finit');
		$this->assertTrue($played['walked'], 'à x2 juste avant son deuxième aller de '.$played['start'].' s, le pousseur a déjà joué');
		$this->assertFalse($unplayed['walked'], 'à x2 juste avant son premier aller de '.$unplayed['start'].' s, le pousseur n\'a rien joué');

	}

	/**
	 * Revenu à x1, le retard se résorbe sans geste inventé : la camionnette passe sous 26,7 s en 110 s au plus, le quai sous 20 s en
	 * 30 s, et en 60 s au pire, quand des palettes coupent ses retours. Les instants joués sont les pires d'un balayage de toute
	 * l'année. La camionnette en retard attend à sa place, immobile, et un pousseur en route finit sa traite du même pas.
	 */
	public function testReturnToX1(): void {

		$result = $this->read();

		foreach(['studied' => 21, 'studiedPallet' => 21] as $name => $limit) {

			$this->assertTrue(array_sum(array_column($result[$name]['returns'], 'held')) > 0, $name.' : la camionnette a attendu à l\'un de ces retours');

			foreach($result[$name]['returns'] as ['factor' => $factor, 'change' => $change, 'van' => $van, 'quay' => $quay, 'strays' => $strays, 'heldMoved' => $heldMoved]) {
				$label = $name.', x'.$factor.' puis x1 à '.$change.' s';
				// 110 s et non 80 : le déchargement tient les portes ouvertes au début du mois qui suit l'arrivée, et ce début de mois
				// ne ressemble à aucun autre du cycle, donc le marché ne rattrape le calendrier que par cycles entiers (`TownPlayed.choose()`)
				$this->assertTrue($van <= 110, $label.' : la camionnette passe sous 26,7 s de retard en '.$van.' s');
				$this->assertTrue($quay <= $limit, $label.' : le quai passe sous 20 s de retard en '.$quay.' s');
				$this->assertEquals(0, $strays, $label.' : un pousseur qui n\'est pas en route se tient à son poste');
				$this->assertEquals(0, $heldMoved, $label.' : le marché qui attend ne bouge pas');
			}

			$returnOnWalk = $result[$name]['returnOnWalk'];

			$this->assertTrue($returnOnWalk['walker'] !== NULL, $name.' : un pousseur est en route quand la lecture revient à x1');
			$this->assertTrue(abs($returnOnWalk['pace'] - 1) < .01, $name.' : il finit sa traite à l\'allure de x1, et non à '.$returnOnWalk['pace']);
			$this->assertEquals([], $returnOnWalk['jumps'], $name.' : aucun pousseur ne se téléporte à son retour');
			$this->assertEquals(0, $returnOnWalk['strays'], $name.' : aucun pousseur ne reste hors de son poste une fois rentré');

		}

	}

	/**
	 * Revenu à x1 à n'importe quel instant de l'année, le quai n'a plus au plus qu'un mois de retard dès son premier début de mois.
	 * D'ici là, ce retard ne croît pas. Une pièce en route n'est ni coupée ni posée en chemin, et un pousseur reste à son poste. Sur
	 * les exercices aux mois de livraison et d'équipement qui séparaient le plus les états du quai, chaque mois et plusieurs instants par mois.
	 */
	public function testReturnWithinAMonth(): void {

		$result = $this->read();

		foreach($result['returning'] as $name => ['runs' => $runs, 'waited' => $waited, 'late' => $late, 'grew' => $grew, 'cut' => $cut, 'surged' => $surged, 'strays' => $strays]) {

			$this->assertTrue($runs >= 80, $name.' : le retour se joue à '.$runs.' instants');
			$this->assertTrue($waited > 0, $name.' : un retour attend le début de mois du quai, '.$waited.' s au plus');
			$this->assertTrue($waited <= 20 + 2 * $result['step'], $name.' : un retour attend le début de mois du quai '.$waited.' s au plus');
			$this->assertEquals([], $late, $name.' : aucun début de mois ne laisse plus de 20 s de retard au quai');
			$this->assertEquals(0, $grew, $name.' : le retard ne croît pas avant ce début de mois');
			$this->assertEquals(0, $cut, $name.' : aucune pièce en route n\'est coupée');
			$this->assertEquals(0, $surged, $name.' : aucune pièce n\'apparaît en chemin');
			$this->assertEquals(0, $strays, $name.' : un pousseur qui n\'est pas en route se tient à son poste');

		}

	}

	/**
	 * Le quai ne rejoint un mois que s'il l'attend à la même place : là où un mobile finirait ailleurs, il joue le mois suivant.
	 */
	public function testReturnKeepsItsPlaces(): void {

		$result = $this->read();

		$this->assertTrue(count($result['parted']) >= 3, 'le quai joue encore '.count($result['parted']).' mois après son retour');

		foreach($result['parted'] as $index => $month) {
			if($index > 0) {
				$this->assertEquals($result['parted'][$index - 1] + 1, $month, 'sans mois attendu à la même place, le quai joue le mois suivant');
			}
		}

	}

	/**
	 * Ce qui dépend d'un mobile suit son horloge : le rideau, la grille, le tas du hangar et l'étal, la fumée, ce qui barre une pièce, et
	 * chacun est dessiné à son instant. Le calendrier se sépare bien d'eux, sans quoi tout cela ne prouverait rien.
	 */
	public function testEverythingFollowsItsClock(): void {

		$frames = $this->read()['frames'];

		$this->assertTrue($frames['apart'] > 100, 'à x2, le quai se sépare du calendrier, sur '.$frames['apart'].' images');
		$this->assertEquals([], $frames['far'], 'chaque mobile se dessine à son instant');
		$this->assertEquals(0, $frames['shutter'], 'le rideau suit le quai');
		$this->assertEquals(0, $frames['gate'], 'la grille suit le quai');
		$this->assertTrue($frames['marketApart'] > 100, 'à x2, le marché se sépare du calendrier, sur '.$frames['marketApart'].' images');
		$this->assertEquals(0, $frames['harvest'], 'le tas du hangar et l\'étal suivent celui qui prend à l\'un et pose sur l\'autre, à l\'horloge du marché');
		$this->assertTrue($frames['openingOpen'] > 0 and $frames['openingApart'] > 0, 'les vantaux s\'ouvrent, sur '.$frames['openingOpen'].' images, et leur instant se sépare du calendrier sur '.$frames['openingApart']);
		$this->assertEquals(0, $frames['opening'], 'les vantaux du hangar s\'ouvrent pour la camionnette et le tracteur, chacun à son instant');
		$this->assertEquals(0, $frames['rolling'], 'la fumée suit le tracteur');
		$this->assertTrue($frames['solidsSeen'] > 0, 'des solides barrent les pièces');
		$this->assertEquals(0, $frames['solids'], 'ce qui barre une pièce se tient où le véhicule est dessiné');

	}

	/**
	 * Sans plan, la remorque ne se dessine que le temps d'un trajet vers la concession : elle n'arrête une pièce que lorsque le
	 * tracteur la tire à son horloge, et non à celle du calendrier, qui passe ce mois sans lui.
	 */
	public function testTrailerFollowsTheTractor(): void {

		$towed = $this->read()['towed'];

		$this->assertTrue($towed['drawn'] > 0, 'le tracteur tire sa remorque, sur '.$towed['drawn'].' images');
		$this->assertTrue($towed['apart'] > 0, 'l\'horloge du tracteur et le calendrier se contredisent sur la remorque, sur '.$towed['apart'].' images');
		$this->assertEquals(0, $towed['wrong'], 'ce qui barre une pièce est la remorque dessinée');

	}

	/**
	 * Une pièce suit l'horloge du quai, un client celle du marché. Il s'écarte de la pièce dessinée, et d'elle seule : lu à sa propre
	 * horloge, le pas de côté laissait les pièces de la fin du quai traverser celui que le marché avait déjà fini de jouer.
	 */
	public function testYieldFollowsDrawnCoins(): void {

		$yielding = $this->read()['yielding'];

		$this->assertTrue($yielding['apart'] >= 5, 'le client et le quai se séparent de '.$yielding['apart'].' s');
		$this->assertEquals(round($yielding['size'], 4), round($yielding['onDrawn'], 4), 'il s\'écarte de la pièce à sa hauteur à l\'horloge du quai');
		$this->assertEquals(0.0, round($yielding['onOwn'], 4), 'il ne s\'écarte pas de celle qui n\'y est qu\'à la sienne');
		$this->assertTrue($yielding['calls'] > 0, 'chaque personne se pose, sur '.$yielding['calls'].' lectures');
		$this->assertEquals(0, $yielding['callsWithout'], 'toutes les personnes dessinées lisent les pièces au quai, partenaire d\'une remise compris');

	}

	/**
	 * Une pause au bouton gèle ce qu'on voit ; un saut rend l'état de x1, et la même pile qu'à la vitesse d'où l'on vient : une pile
	 * dit la valeur du jour. Ce qui roule attend le quai.
	 */
	public function testPauseAndJump(): void {

		$result = $this->read();

		$this->assertTrue($result['paused']['time'], 'la pause arrête le calendrier');
		$this->assertFalse($result['paused']['aligned'], 'la pause ne ramène personne à l\'instant du calendrier');
		$this->assertEquals([], $result['paused']['moved'], 'la pause gèle les mobiles où ils sont');

		$this->assertTrue($result['jumped']['aligned'], 'un saut rend l\'instant du calendrier');
		$this->assertEquals([], $result['jumped']['far'], 'après un saut, chacun se tient à sa place de x1');
		$this->assertTrue($result['jumped']['piles'], 'à la même date, les piles sont les mêmes à x2 et après un saut');

		[$before, $after] = $result['coinsAtQuay'];
		$this->assertTrue($after > $before, 'une pièce ne roule qu\'une fois le quai à son départ, '.$before.' puis '.$after.' pièces posées');

	}

	/**
	 * La clôture garde sa durée de x1, et les mobiles finissent leur mois une fois le calendrier au bout. Un exercice ouvert s'arrête
	 * à la fin de l'année, et ils finissent de même.
	 */
	public function testEndOfReading(): void {

		$result = $this->read();
		$finish = $result['finish'];
		$unclosed = $result['unclosed'];

		$this->assertTrue($finish['closes'], 'cet exercice a une clôture');
		$this->assertFalse($unclosed['closes'], 'sans clé de clôture dans la charge, l\'exercice est ouvert');
		$this->assertEquals(0, $unclosed['framesToEnd'], 'l\'exercice ouvert n\'a pas de clôture à jouer');
		$this->assertTrue($unclosed['stopped'], 'il s\'arrête à la fin de l\'année');
		$this->assertTrue(abs($finish['framesToEnd'] - $finish['closing']) <= 1, 'la clôture dure '.$finish['closing'].' images comme à x1, et non '.$finish['framesToEnd']);

		foreach(['finish', 'unclosed'] as $name) {
			$this->assertTrue(abs($result[$name]['framesToYearEnd'] - 150) <= 3, $name.' : la fin de l\'année va à x2, en '.$result[$name]['framesToYearEnd'].' images');
			$this->assertTrue($result[$name]['atEnd'] < $result[$name]['year'], $name.' : au bout du calendrier, le quai n\'a pas fini son mois');
			$this->assertTrue($result[$name]['finished'] >= $result[$name]['year'], $name.' : il le finit, en '.$result[$name]['framesAfterEnd'].' images');
		}

	}

	/**
	 * Une structure sans plan : les équipiers du champ dessiné n'ont pas de mois à sauter, ils finissent un tour et reprennent à
	 * celui du calendrier, sans retard au-delà de deux tours, à x2, à x1,5 et quand la vitesse change en plein tour. Passé la fin de
	 * l'année, personne ne repart pour un tour. Sans champ ni étalage, il manque des mobiles, et la lecture reste la même.
	 */
	public function testWithoutPlan(): void {

		$result = $this->read();
		$drawn = $result['drawn'];
		$empty = $result['empty'];

		$this->assertTrue($drawn['tractor'] and $drawn['van'], 'sans plan, le champ dessiné garde son tracteur et sa camionnette');
		$this->assertTrue($drawn['pickers'] > 0, 'sans plan, des équipiers cueillent');

		$this->assertFalse($empty['tractor'], 'sans plan ni champ dessiné, il n\'y a pas de tracteur');
		$this->assertFalse($empty['van'], 'sans étalage, il n\'y a pas de camionnette');

		foreach($drawn['runs'] as ['first' => $first, 'second' => $second, 'changed' => $changed, 'lag' => $lag, 'relaunched' => $relaunched]) {

			$label = 'x'.$first.' puis x'.$second;

			$this->assertTrue(abs($changed - .5) < .1, $label.' : la vitesse change au milieu d\'un tour, et non à '.$changed.' du tour');
			$this->assertTrue($lag <= 2 * $drawn['lap'] + 1, $label.' : les équipiers gardent moins de deux tours de '.$drawn['lap'].' s de retard, et non '.$lag.' s');
			$this->assertEquals(0, $relaunched, $label.' : personne ne repart pour un tour une fois l\'année au bout');

		}

		$this->assertTrue(array_sum(array_column($drawn['runs'], 'stopped')) > 0, 'un équipier finit un tour après la fin de l\'année et reste à son poste');

		foreach(['drawn', 'empty'] as $name) {

			$this->assertEquals(0, $result[$name]['pushers'], $name.' : aucun pousseur');

			foreach($result[$name]['runs'] as ['first' => $first, 'second' => $second, 'wall' => $wall, 'faster' => $faster]) {

				$label = $name.', x'.$first.' puis x'.$second;
				$limit = $result[$name]['yearEnd'] / min($first, $second) + 40 + 1;

				$this->assertTrue($wall <= $limit, $label.' : tout le monde a fini à '.$wall.' s, sous '.$limit.' s');
				$this->assertEquals(0, $faster, $label.' : personne ne saute');

			}

		}

	}

	private const SCRIPT = <<<'JS'
const directory = __DIRECTORY__;

require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

(async () => {
	const { readFileSync } = await import("node:fs");
	const vm = await import("node:vm");
	const lib = directory + "/base/scene/static/lib/";
	const js = directory + "/base/scene/static/js/";
	const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
	const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
	const { sceneBuildModel } = await import("file://" + js + "model.js");
	const stage = await import("file://" + js + "stage.js");
	const modules = {};
	for(const name of ["geometry", "species", "stage", "crop", "fruit", "figure", "building"]) {
		modules[name] = await import("file://" + js + name + ".js");
	}
	const read = file => readFileSync(directory + "/" + file);
	const json = file => JSON.parse(read(file).toString("utf8"));
	const pair = folder => {
		const bin = read(folder + "/models.bin");
		return { index: JSON.parse(read(folder + "/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
	};
	const common = pair("base/scene/static/model");
	const town = pair("accounting/town/static/model");
	const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
	const any = () => new Proxy(function() {}, {
		get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
		set: (target, key, value) => { target[key] = value; return true; },
		apply: () => any(),
		construct: () => any()
	});
	const files = ["framework/util/static/js/number.js", "base/scene/static/js/loader.js", "base/scene/static/js/fullscreen.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "production/map/static/js/sceneFauna.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townSky.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townPhoto.js", "accounting/town/static/js/townTrees.js", "accounting/town/static/js/townConvoys.js", "accounting/town/static/js/townBubbles.js", "accounting/town/static/js/townSheet.js"];
	const source = files.map(file => read(file).toString("utf8")).join("\n");
	const context = vm.createContext({ window: { devicePixelRatio: 1, scrollY: 0 }, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, clearTimeout, setTimeout, matchMedia: () => ({ matches: false }), getComputedStyle: () => ({ getPropertyValue: () => "10px" }), ResizeObserver: any(), SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; }, AbortController, Intl, location: { search: "" }, URLSearchParams, structuredClone });
	const { SceneLoader, SceneCrew, TownScene, TownQuay, TownVehicles, TownPeople, TownPlayed, TownPlaces, TownMotion, TownCoins } = vm.runInContext(source + "\n;({ SceneLoader, SceneCrew, TownScene, TownQuay, TownVehicles, TownPeople, TownPlayed, TownPlaces, TownMotion, TownCoins })", context);

	const months = Array.from({ length: 12 }, (_, month) => "2025-" + String(month + 1).padStart(2, "0"));
	const flow = () => months.map((_, month) => 1000 + 500 * month);
	const none = () => months.map(() => 0);
	const both = account => ({ account, label: account, in: flow(), out: flow() });
	const sold = (amounts = flow().map(amount => 6 * amount)) => ({ total: amounts, top: [{ name: "Tomate", fqn: "tomate", color: "#c0392b", months: amounts }], others: { count: 0, months: none() }, none: none() });
	const plan = () => {
		const [lng0, lat0] = [3.1, 45.6];
		const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
		const ky = 110540;
		const at = ({ x, n }) => [lng0 + x / kx, lat0 + n / ky];
		const sizes = [[2, 98, 38], [5, 90, 51], [6, 55, 46], [7, 27, 23], [34, 36, 29], [38, 92, 91], [96, 151, 53], [309, 34, 21], [932, 127, 91], [1642, 184, 117], [1643, 140, 114], [1664, 231, 223]];
		const zones = sizes.map(([id, length, width], index) => {
			const turn = .37 * index;
			const center = { x: -450 + (index % 4) * 300, n: -300 + Math.floor(index / 4) * 300 };
			const corner = (u, w) => ({ x: center.x + u * Math.cos(turn) - w * Math.sin(turn), n: center.n + u * Math.sin(turn) + w * Math.cos(turn) });
			const points = [[-1, -1], [1, -1], [1, 1], [-1, 1], [-1, -1]].map(([u, w]) => corner(u * length / 2, w * width / 2));
			return { id, corner, coordinates: points.map(at), area: length * width };
		});
		const weeks = (from, to) => Array.from({ length: to - from + 1 }, (_, index) => "2025-W" + String(from + index).padStart(2, "0"));
		const spans = [[1, 12], [13, 24], [25, 36], [37, 47]];
		return {
			version: 2, structure: 1, name: null, season: 2025, center: [lng0, lat0],
			zones: zones.map(({ id, area, coordinates }) => ({ id, name: String(id), area, coordinates })),
			plots: zones.map(({ id, area }) => ({ id, name: null, zone: id, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area, coordinates: null })),
			beds: zones.map(({ id }) => ({ id, name: String(id), plot: id, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
			bedsDrawn: zones.map(({ id, corner }) => ({ bed: id, plot: id, season: 2025, corner: at(corner(5, 3)), angle: .3 })),
			layers: [], decor: [], buildings: [],
			terrain: { grass: "tender", soil: "loam" },
			places: zones.map(({ id }, index) => ({ id, bed: id, series: index % spans.length + 1, length: 10 })),
			series: spans.map(([from, to], index) => ({ id: index + 1, name: "Série " + (index + 1), season: 2025, cycle: "annual", status: "open", start: "2025-01-01", stop: "2025-12-31", cultivations: [{ id: index + 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: weeks(from, to), harvestWeeksExpected: [], harvestDone: false }] })),
			actions: [],
			columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
			tasks: [], harvests: [], crew: []
		};
	};
	const unsold = () => ({ total: none(), top: [], others: { count: 0, months: none() }, none: none() });
	const mount = async (assets, plans, selling = true, paid = [], closed = true, amounts = undefined) => {

		const payload = {
			version: 2,
			structure: 1,
			financialYear: { id: 1, start: "2025-01-01", end: "2025-12-31", months },
			...(closed ? { closing: { date: "2025-12-31" } } : {}),
			treasury: { opening: 50000, in: flow().map(amount => 10 * amount), out: flow().map(amount => 8 * amount), balance: months.map(() => 50000), weeks: [], lowest: { date: "2025-01-10", balance: 100 } },
			places: {
				customers: [{ ...both("70100000"), in: flow().map(amount => 6 * amount) }],
				// Des achats en deçà de la palette pleine : pleine, sa caisse entre encore dans la remorque aux mains du magasinier
				suppliers: Object.keys(TownQuay.FAMILIES).map((family, index) => ({ ...both("6010000" + index), in: none(), out: months.map((_, month) => paid.includes(month) ? 9000 : 0), family })),
				investments: [{ ...both("21820000"), out: flow().map(amount => 3 * amount) }],
				associates: [both("45500000")],
				// De la TVA versée qui roule sur la rue du sud quand la camionnette y part, un mois sur quatre
				state: [{ ...both("44566000"), out: months.map((_, month) => (month % 4 === 2) ? 40000 : 0) }],
				staff: [both("64100000")],
				other: [both("75800000")]
			},
			result: { income: flow(), expense: flow() },
			balances: Object.fromEntries(__BALANCES__.map(root => [root, { opening: 0, months: none() }])),
			assets,
			sales: selling ? { plants: sold(amounts), products: sold(amounts) } : { plants: unsold(), products: unsold() },
			...((plans === undefined) ? {} : { plan: plans })
		};
		const texts = {
			months,
			monthsShort: months,
			structure: "Les Jardins du Val",
			head: { year: "", months, season: "" },
			treasury: { title: "", opening: "", lowest: "", lowestOn: "{value}" },
			places: Object.fromEntries(Object.keys(TownScene.PLACES).map(place => [place, place])),
			families: Object.fromEntries(Object.keys(TownQuay.FAMILIES).map(family => [family, family])),
			associates: { owed: "{value}", owing: "{value}" },
			bank: { owed: "{value}", owing: "{value}" },
			complements: { staff: "{value}", associates: "{value}" },
			stock: { name: "", change: "{value}" },
			result: { title: "", since: "", lastDayCard: { opening: "{value}", before: "{value}", note: "{value}" } },
			bubbles: {},
			convoys: { 68: "", 747: "" },
			sales: { title: "", sets: { plants: "Espèces", products: "Produits" }, others: { plants: "", products: "" } }
		};
		const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify(texts) } }));
		const CSS2DObject = class extends THREE.Object3D { constructor(element) { super(); this.element = element; } };
		scene.draw({ THREE: { ...THREE, WebGLRenderer: any() }, addons: { ...addons, MapControls: class { constructor(object) { this.object = object; this.target = new THREE.Vector3(); } update() {} addEventListener() {} getDistance() { return this.object.position.distanceTo(this.target); } }, CSS2DObject, CSS2DRenderer: any() }, sceneBuildModel }, town, any(), stage);
		scene.sheets.has = () => false;

		const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };
		const shared = { three: { THREE, addons, sceneBuildModel }, modules, baked: common, catalog, choices: json("base/scene/static/building/choices.json") };
		SceneLoader.loadBake = (target, name) => Promise.resolve(name === "town" ? town : common);
		SceneLoader.loadFigure = () => Promise.resolve({ geometry: modules.geometry, figure: modules.figure });
		SceneLoader.loadCrop = (target, names) => Promise.resolve(SceneLoader.create(shared, names));
		SceneCrew.prepare = () => Promise.resolve(null);
		// Le montage de la page, sans écran : le tracé du vol et les calques lisent le DOM, et le semis lit le sentier de la
		// saison, que la première image pose
		scene.loaded = true;
		scene.play(false);
		scene.traceFlight = () => {};
		scene.readOverlays = () => {};
		scene.time = 0;
		scene.frame(1000);
		scene.park();
		scene.populate();
		scene.dig();
		scene.sow();
		scene.grow();
		await new Promise(resolve => setTimeout(resolve, 50));
		scene.loaded = true;
		scene.play(false);
		scene.traceFlight = () => {};

		// Ce qui ne se voit qu'à l'écran et ne déplace aucun solide : les bulles, l'étoile, le retour des nuages, le survol
		// et la caméra
		scene.spread = () => [];
		scene.bubbles.update = () => [];
		scene.star.update = () => {};
		scene.season.bringBack = () => {};
		scene.hover = () => {};
		scene.followCamera = () => {};

		return scene;

	};

	const STEP = .05;
	const quay = TownVehicles.UNLOAD;
	const van = TownVehicles.VAN;
	const equipped = list => list.map(month => ({ month, label: "Matériel de transport", value: 9000, equipment: true }));

	// Deux exercices dont les mois se ressemblent comme ceux de deux exercices réels : un quai qui revient au même état chaque
	// mois, et un dont la palette de certains mois coupe ces retours, ce qui fait son retard le pire au retour à x1
	const scene = await mount(equipped([0, 1, 2, 3, 4, 5, 9, 10]), [plan()]);
	const palletScene = await mount(equipped([0, 1, 2, 3, 4, 5, 6, 9]), [plan()], true, [7, 8, 10, 11]);

	const placeIn = ({ vehicles: { vehicles }, people: { people } }, key, time) => {
		if(vehicles[key] !== undefined) {
			return TownVehicles.placeAt(vehicles[key], time)[0].slice(0, 2);
		}
		const { x, z } = TownPeople.placeAt(people[key], time);
		return [x, z];
	};

	// La lecture à l'horloge du mur, du début de l'exercice à la fin de tous les mobiles, comme `frame()` la mène, sans ses
	// écritures : `getFactor` donne la vitesse à chaque pas, et `visit` lit le pas joué
	const replay = (target, getFactor, visit = () => {}) => {

		const end = target.getEnd();
		const yearEnd = target.getYearEnd();
		const clocks = target.played;
		let [now, wall] = [1000, 0];

		target.time = 0;
		clocks.watch(0);

		while(wall < 900) {

			wall += STEP;
			now += STEP * 1000;

			const factor = getFactor(wall);

			target.time = Math.min(target.time + STEP * ((target.time >= yearEnd) ? 1 : factor), end);
			target.speed = { factor };
			target.playing = (target.time < end);
			clocks.tick(now);

			const year = Math.min(target.time, yearEnd);

			visit(wall, year, factor);

			if(target.time === end && (clocks.aligned || (clocks.clocks.every(({ keys: [key] }) => clocks.at(key, year) >= yearEnd - .001) && clocks.pushers.every(({ walk }) => walk === -1) && clocks.pickers.every(({ time }) => time >= yearEnd - .001)))) {
				break;
			}

		}

		return wall;

	};

	// Ce que donnent les vitesses sur l'exercice `target`
	const study = target => {

		const { played, vehicles: { vehicles }, people: { people } } = target;
		const keys = [...Object.keys(vehicles), ...Object.keys(people)];
		const placeOf = (key, time) => placeIn(target, key, time);

		// Un saut de mois ne se voit pas : une personne garde sa place, son cap, son geste et ce qu'elle porte
		const getPosture = (key, month) => {

			if(people[key] === undefined) {
				return '';
			}

			const { x, z, heading, pose, carry } = TownPeople.getStep(people[key], Math.min(month * TownScene.MONTH, target.getYearEnd()));

			return [Math.round(x * 100), Math.round(z * 100), Math.round(heading * 100), pose, carry].join();

		};

		// Ce qu'une lecture a joué : les pas de chaque mobile, les équipements vus de bout en bout, les allers et le retard
		const measure = getFactor => {

			const previous = {};
			const speeds = Object.fromEntries(keys.map(key => [key, []]));
			const cargo = (vehicles[TownVehicles.TRACTOR].cargo).filter(({ equipment }) => equipment).map(({ appear, park }) => ({ appear, park, begun: false, done: false }));
			const walks = {};
			const departures = [];
			const reached = {};
			const reachedLate = {};
			const reachedAhead = {};
			const lags = [];
			const clockMonths = new Map();
			let [skips, skipsChanged] = [0, 0];
			let [offClock, strays, lastWalk, calendarEnd, tractorBefore, held, heldMoved, heldBefore, behind, postedBefore] = [0, 0, 0, null, 0, 0, 0, null, 0, false];

			const wall = replay(target, getFactor, (wall, year, factor) => {

				for(const key of keys) {

					const place = placeOf(key, played.at(key, year));

					if(previous[key] !== undefined) {
						speeds[key].push(Math.hypot(place[0] - previous[key][0], place[1] - previous[key][1]) / STEP);
					}

					previous[key] = place;

				}

				if(played.aligned) {
					return;
				}

				for(const clock of played.clocks) {

					const before = clockMonths.get(clock) ?? clock.month;

					if(clock.month > before + 1 && clock.month < played.months) {
						skips++;
						skipsChanged += clock.keys.some(key => getPosture(key, before + 1) !== getPosture(key, clock.month)) ? 1 : 0;
					}

					clockMonths.set(clock, clock.month);

				}

				const tractor = played.at(TownVehicles.TRACTOR, year);

				if(tractor - tractorBefore < .5) {
					for(const crate of cargo) {
						crate.begun ||= (tractorBefore <= crate.appear && crate.appear <= tractor);
						crate.done ||= (crate.begun && tractorBefore <= crate.park && crate.park <= tractor);
					}
				}

				tractorBefore = tractor;

				if(played.market.held !== null) {

					const still = played.market.keys.map(key => placeOf(key, played.at(key, year)).join()).join("|");

					held++;
					heldMoved += (heldBefore !== null && still !== heldBefore) ? 1 : 0;
					heldBefore = still;

				} else {
					heldBefore = null;
				}

				for(const pusher of played.pushers) {

					const { trips, at } = people[pusher.role];

					trips.forEach((trip, index) => {
						if(trip.to > 0 && trip.start <= played.shared && target.time < target.getYearEnd()) {
							reached[pusher.role + index] ??= wall;
							reachedLate[pusher.role + index] ??= target.time - played.getWeek(trip).start;
							reachedAhead[pusher.role + index] ??= played.shared - trip.start;
						}
					});

					if(pusher.walk !== -1) {

						lastWalk = wall;
						offClock += (pusher.time !== played.shared) ? 1 : 0;

						if(walks[pusher.role] === undefined) {
							walks[pusher.role] = pusher.walk;
							departures.push({ role: pusher.role, start: trips[pusher.walk].start, first: departures.some(({ role }) => role === pusher.role) === false, length: played.getBack(trips, pusher.walk) - trips[pusher.walk].start, wall, ahead: pusher.time - trips[pusher.walk].start, late: year - played.getWeek(trips[pusher.walk]).start, month: Math.floor(year / TownScene.MONTH) });
						}

					} else {

						delete walks[pusher.role];

						const { x, z } = TownPeople.placeAt(people[pusher.role], pusher.time);

						strays += (x !== at[0] || z !== at[1]) ? 1 : 0;

					}

				}

				// Tous à leur poste depuis l'image d'avant, leur horloge commune a rattrapé le calendrier
				const posted = played.pushers.every(({ walk }) => walk === -1);

				behind += (posted && postedBefore && played.shared < year) ? 1 : 0;
				postedBefore = posted;

				calendarEnd ??= (target.time >= target.getEnd()) ? wall : null;
				lags.push({ wall, factor, quay: year - played.at(quay, year), van: year - played.at(van, year) });

			});

			// Les allers d'avant le premier départ de chacun : l'instant où l'horloge commune les a atteints avant la fin de l'année, et ce que leur départ d'alors aurait coûté
			const skipped = (played.aligned) ? [] : played.pushers
				.flatMap(({ role }) => people[role].trips.flatMap((trip, index) => (trip.to > 0 && trip.start < (departures.find(departure => departure.role === role)?.start ?? Infinity)) ? [{ role, start: trip.start, length: played.getBack(people[role].trips, index) - trip.start, reached: reached[role + index] ?? null, late: reachedLate[role + index] ?? null, ahead: reachedAhead[role + index] ?? null, over: (reached[role + index] ?? 0) + played.getBack(people[role].trips, index) - trip.start - calendarEnd }] : []));

			const refused = skipped.filter(({ role }) => departures.some(departure => departure.role === role) === false);

			return { wall, speeds, equipments: cargo.filter(({ done }) => done).length, cargo: cargo.length, departures, skipped, refused, offClock, strays, lastWalk, calendarEnd, lags, held, heldMoved, behind, skips, skipsChanged };

		};

		// Une allure de x1 tient lieu de plafond à chaque mobile, parmi ses pas qui avancent, sauf ceux que x1 prend d'un coup, qui ne sont pas des allures
		const getLimits = speeds => Object.fromEntries(Object.entries(speeds).map(([key, list]) => {
			const moves = list.filter(speed => speed > 0).sort((a, b) => a - b);
			return [key, 1.3 * (moves[Math.floor(moves.length * .99)] ?? 0)];
		}));
		const getJumps = (speeds, limits) => Object.fromEntries(Object.entries(speeds).map(([key, list]) => [key, list.filter(speed => speed > limits[key] + .001).length]));

		const reference = measure(() => 1);
		const limits = getLimits(reference.speeds);
		const jumpsReference = getJumps(reference.speeds, limits);

		const readRun = getFactor => {

			const run = measure(getFactor);
			const worst = {};

			for(const [key, count] of Object.entries(getJumps(run.speeds, limits))) {
				if(count > jumpsReference[key]) {
					worst[key] = [jumpsReference[key], count];
				}
			}

			return { ...run, speeds: undefined, jumps: worst };

		};

		// Le temps qu'il faut à un retard pour passer sous `threshold` une fois revenu à x1, et y rester
		const getLastOver = (lags, name, threshold, since) => lags.filter(({ wall, [name]: lag }) => wall >= since && lag >= threshold).reduce((last, { wall }) => wall, since) - since;

		const runs = { x2: readRun(() => 2), x15: readRun(() => 1.5) };
		const returns = [];

		for(const [factor, change] of [[2, 30], [2, 40], [2, 57], [2, 70], [2, 80], [1.5, 45], [1.5, 97], [1.5, 123]]) {

			const { jumps, lags, strays, held, heldMoved } = readRun(wall => (wall < change) ? factor : 1);

			returns.push({ factor, change, jumps, strays, held, heldMoved, van: getLastOver(lags, "van", 26.7, change), quay: getLastOver(lags, "quay", 20, change) });

		}

		// Le retour à x1 alors qu'un pousseur est en route : il finit sa traite du même pas, et les autres ne le font pas sauter
		const returnOnWalk = (() => {

			const clockBefore = {};
			let walker = null;
			let walk = -1;
			let pace = 0;

			const { jumps, strays } = readRun(() => {

				if(walker === null && played.aligned === false) {
					walker = played.pushers.find(({ walk }) => walk !== -1) ?? null;
					walk = walker?.walk ?? -1;
				}

				if(walker !== null && walker.walk === walk) {
					pace = Math.max(pace, (clockBefore[walker.role] === undefined) ? 0 : (walker.time - clockBefore[walker.role]) / STEP);
					clockBefore[walker.role] = walker.time;
				}

				return (walker === null) ? 2 : 1;

			});

			return { walker: walker?.role ?? null, pace, jumps, strays };

		})();

		return {
			reference: { jumps: jumpsReference, wall: reference.wall, end: target.getEnd(), yearEnd: target.getYearEnd() },
			trips: TownPeople.PUSHERS.map(role => people[role].trips.filter(({ to }) => to > 0).length),
			x2: { ...runs.x2, lags: undefined },
			x15: { ...runs.x15, lags: undefined },
			returns,
			returnOnWalk
		};

	};

	const studied = study(scene);
	const studiedPallet = study(palletScene);

	// L'étal et le tas dessinés par la scène à chaque pas d'une lecture : leur compte, la plus forte montée d'un pas à l'autre, et les
	// montées qui ne suivent aucune pose, lue à l'horloge de celui qui charge et non au calendrier, pour une lecture hors de x1.
	// `onStep` lit le pas joué
	const readStall = (target, getFactor, onStep = () => {}) => {

		const { harvest } = target;
		const windows = harvest.loads.flatMap(({ stows }) => stows.map(stow => [stow, stow + 2 * STEP]));
		const read = { most: 0, rise: 0, strays: 0, changed: 0, end: 0, pile: 0 };
		let previous = null;

		replay(target, getFactor, (wall, year, factor) => {

			target.showHarvest(year);

			const stall = harvest.meshes.stall[0].count;

			if(previous !== null && stall > previous) {
				read.rise = Math.max(read.rise, stall - previous);
				const loader = target.played.at('loader', year);
				read.strays += windows.some(([from, to]) => loader >= from && loader <= to) ? 0 : 1;
			}

			read.most = Math.max(read.most, stall);
			read.changed += (stall !== harvest.getState(year).stall) ? 1 : 0;
			read.end = stall;
			read.pile = harvest.meshes.pile[0].count;
			previous = onStep(wall, year, stall, previous) ?? stall;

		});

		return read;

	};

	const stallOf = target => {

		const stows = target.harvest.loads.map(({ stows }) => stows.at(-1)).filter(stow => stow < target.getYearEnd());
		const [first, second] = [stows[0], stows.at(-1)];
		const runs = [];

		for(const factor of [1.5, 2]) {
			for(let leave = 0; leave <= 80; leave += 5) {
				const { most, end, pile, rise, strays } = readStall(target, wall => (wall < leave) ? 1 : factor);
				runs.push({ factor, leave, most, end, pile, rise, strays });
			}
		}

		// Jusqu'à la première pose du chargement suivant, à l'horloge de celui qui charge : toute montée avant elle rejouerait la
		// première
		const left = { rises: 0 };
		const leave = first + .5;
		const following = target.harvest.loads.map(({ stows }) => stows[0]).find(stow => stow > first) ?? Infinity;

		readStall(target, wall => (wall < leave) ? 1 : 2, (wall, year, stall, previous) => {
			left.rises += (wall >= leave && target.played.at('loader', year) < following && previous !== null && stall > previous) ? 1 : 0;
		});

		const back = { rises: 0, shown: null, expected: null };
		let isBack = false;
		const clocks = target.played;

		readStall(target, () => 2, (wall, year, stall, previous) => {

			if(isBack && previous !== null && stall > previous) {
				back.rises++;
			}

			if(isBack && back.shown === null) {
				back.shown = stall;
				back.expected = target.harvest.getState(year).stall;
			}

			if(isBack === false && year > second + 10) {
				isBack = true;
				target.time = second + .5;
				clocks.watch(target.time);
				return target.harvest.getState(target.time).stall;
			}

			return null;

		});

		return { reference: readStall(target, () => 1), runs, left, back };

	};

	const stall = { studied: stallOf(scene), studiedPallet: stallOf(palletScene) };

	const { played, vehicles: { vehicles }, people: { people } } = scene;
	const keys = [...Object.keys(vehicles), ...Object.keys(people)];
	const placeOf = (key, time) => placeIn(scene, key, time);

	// La lecture par `frame()`, avec ce qu'elle écrit : à x1, chacun est à l'instant du calendrier
	const places = () => Object.fromEntries(keys.filter(key => people[key]?.aside === undefined || people[key].aside === null).map(key => {
		const position = (vehicles[key] !== undefined) ? scene.vehicles.groups[key][0].position : scene.people.figures[key].body.root.position;
		return [key, [position.x, position.z]];
	}));
	const piles = () => scene.coins.piles.map(({ drum, coins }) => [drum.scale.x, coins.visible, coins.scale.y]);
	const far = (read, year, atKey) => Object.entries(read).filter(([key, place]) => {
		const expected = placeOf(key, atKey(key, year));
		return Math.hypot(place[0] - expected[0], place[1] - expected[1]) > .001;
	}).map(([key]) => key);

	const FRAME = TownScene.FRAME_LONGEST;
	const reader = target => {

		let now = 1000000;

		const frame = () => {
			now += FRAME * 1000;
			target.frame(now);
		};
		const start = (time, factor) => {
			target.play(false);
			target.speed = { factor };
			target.time = time;
			frame();
			target.last = null;
			target.play(true);
		};

		return { frame, start };

	};
	const { frame, start } = reader(scene);

	// x1, en lecture de janvier à février, puis la même chose à la main sur quelques instants
	start(0, 1);
	let readingAligned = true;
	let readingFar = [];

	for(let index = 0; index < 300; index++) {
		frame();
		const year = Math.min(scene.time, scene.getYearEnd());
		readingAligned &&= played.aligned;
		readingFar = [...readingFar, ...far(places(), year, (key, time) => time)];
	}

	const pastX1 = scene.time;

	// À x2, chacun à son horloge, ce que la lecture passe à ce qui dépend d'un mobile suivant la même
	const calls = { shutter: [], gate: [], harvest: [], opening: [] };
	const spy = (object, name, record) => {
		const method = object[name];
		object[name] = function(...parameters) {
			record(parameters);
			return method.apply(this, parameters);
		};
	};

	spy(TownVehicles, "getShutter", parameters => calls.shutter.push(parameters[2]));
	spy(TownPlaces, "getGate", parameters => calls.gate.push(parameters[2]));
	spy(scene.harvest, "update", parameters => calls.harvest.push(parameters[0]));
	spy(scene.field, "update", parameters => calls.opening.push(parameters[1]));

	start(0, 2);
	const frames = { apart: 0, marketApart: 0, far: [], shutter: 0, gate: 0, harvest: 0, rolling: 0, solids: 0, solidsSeen: 0, opening: 0, openingOpen: 0, openingApart: 0 };

	for(let index = 0; index < 600; index++) {

		for(const list of Object.values(calls)) {
			list.length = 0;
		}

		frame();

		const year = Math.min(scene.time, scene.getYearEnd());
		const atQuay = played.at(quay, year);
		const atTractor = played.at(TownVehicles.TRACTOR, year);

		frames.apart += (Math.abs(atQuay - year) > 1) ? 1 : 0;
		frames.far = [...frames.far, ...far(places(), year, (key, time) => played.at(key, time))];
		frames.shutter += calls.shutter.some(time => time !== atQuay) ? 1 : 0;
		frames.gate += calls.gate.some(time => time !== atQuay) ? 1 : 0;
		frames.marketApart += (Math.abs(played.at(TownPeople.LOADER, year) - year) > 1) ? 1 : 0;
		frames.harvest += calls.harvest.some(time => time !== played.at(TownPeople.LOADER, year)) ? 1 : 0;

		// Les vantaux s'ouvrent pour le véhicule qui passe, chacun à son instant
		const openingAt = read => Math.max(...[van, TownVehicles.TRACTOR].map(key => TownVehicles.getHangarOpening({ [key]: vehicles[key] }, read(key))));
		const opening = openingAt(key => played.at(key, year));

		frames.opening += (calls.opening.length === 0 || calls.opening.some(value => value !== opening)) ? 1 : 0;
		frames.openingOpen += (opening > 0) ? 1 : 0;
		frames.openingApart += (opening !== openingAt(() => year)) ? 1 : 0;

		const rolling = scene.vehicles.getRolling(year);
		const solids = scene.vehicles.getSolids(year);

		scene.vehicles.played = TownPlayed.ALIGNED;

		const alignedRolling = scene.vehicles.getRolling(atTractor);

		frames.rolling += (JSON.stringify(rolling) !== JSON.stringify(alignedRolling)) ? 1 : 0;

		for(const solid of solids) {
			const [x, z] = TownVehicles.placeAt(vehicles[solid.key], played.at(solid.key, year))[solid.index];
			frames.solids += (Math.hypot(x - solid.x, z - solid.z) > .001) ? 1 : 0;
			frames.solidsSeen++;
		}

		scene.vehicles.played = played;

	}

	// La pile dit la valeur du jour, ce qui roule suit le quai
	const pilesPlayed = piles();
	const timePlayed = scene.time;
	const yearPlayed = Math.min(timePlayed, scene.getYearEnd());
	const pauseAt = Object.fromEntries(keys.map(key => [key, played.at(key, yearPlayed)]));

	// La pause au bouton gèle ce qu'on voit, le quai resté où il était
	scene.play(false);

	for(let index = 0; index < 20; index++) {
		frame();
	}

	const paused = { time: scene.time === timePlayed, aligned: played.aligned, moved: keys.filter(key => played.at(key, yearPlayed) !== pauseAt[key]) };

	// Le saut rend l'état de x1, à la même date
	scene.time = timePlayed + .25;
	frame();
	scene.time = timePlayed;
	frame();

	const jumped = { aligned: played.aligned, far: far(places(), yearPlayed, (key, time) => time), piles: JSON.stringify(piles()) === JSON.stringify(pilesPlayed) };

	// Les pièces en route attendent le quai : pour la même pile, moins de pièces à un quai en retard
	const puts = rolled => {
		const at = played.at;
		let count = 0;
		const put = scene.coins.put;
		played.at = (key, year) => (key === quay) ? rolled : at.call(played, key, year);
		played.aligned = false;
		scene.coins.put = function(...parameters) {
			count++;
			return put.apply(this, parameters);
		};
		scene.coins.update(yearPlayed, scene.pig, () => true);
		scene.coins.put = put;
		played.at = at;
		played.aligned = true;
		return count;
	};
	const coinStart = scene.coins.trips.find(({ start }) => start > TownScene.MONTH).start;
	const coinsAtQuay = [puts(coinStart - .01), puts(coinStart + .2)];

	// Au-delà de x1, une pièce suit l'horloge du quai et un client celle du marché : il s'écarte de la pièce dessinée, et pas de
	// celle que sa propre horloge lirait. Une route posée sur lui amène la pièce à sa hauteur à l'instant voulu
	const yielding = (() => {

		const role = TownPeople.CUSTOMERS[0];
		const person = people[role];
		const { passes } = person;
		const read = { apart: 0, onDrawn: null, onOwn: null, calls: 0, callsWithout: 0 };

		const crossing = ([x, z], rolledNow) => {
			const path = TownMotion.getPath([[x - 20, z], [x + 20, z]], 2);
			const roll = (path.length - TownCoins.HOP_REACH) / TownScene.COIN_SPEED;
			const near = TownPeople.getAcross(path, [x, z])[0];
			return { start: rolledNow - TownCoins.HOP - roll * (near - TownCoins.HOP_REACH) / (path.length - TownCoins.HOP_REACH), entering: true, route: { path, roll, duration: TownCoins.HOP + roll + TownCoins.ENTRY } };
		};

		const placeAt = TownPeople.placeAt;

		replay(scene, () => 2, (wall, year) => {

			if(played.aligned) {
				return;
			}

			const rolled = played.at(quay, year);
			const own = played.at(role, year);

			// `placeAt()` se rappelle lui-même pour un cap, sans les pièces : seul l'appel de `update()` a à les lire
			let depth = 0;

			// La remise d'un geste lit son partenaire : lui aussi se lit devant les pièces dessinées
			TownPeople.placeAt = function(target, time, passing) {
				depth++;
				const placed = placeAt.call(TownPeople, target, time, passing);
				depth--;
				if(depth === 0) {
					read.calls++;
					read.callsWithout += (passing === rolled) ? 0 : 1;
				}
				return placed;
			};
			scene.people.update(year);
			TownPeople.placeAt = placeAt;

			if(Math.abs(own - rolled) < 5 || read.onDrawn !== null) {
				return;
			}

			read.apart = Math.abs(own - rolled);

			const { x, z } = TownPeople.getStep(person, own);
			const aside = list => {
				person.passes = list;
				scene.people.update(year);
				const { position } = scene.people.figures[role].body.root;
				return Math.hypot(position.x - x, position.z - z);
			};

			read.onDrawn = aside([crossing([x, z], rolled)]);
			read.onOwn = aside([crossing([x, z], own)]);
			person.passes = passes;

		});

		read.size = TownPeople.YIELD;

		return read;

	})();

	// Un aller se prend à la première image qui le croise : refusé à celle d'avant, il partirait en cours de route
	const going = (() => {

		const yearEnd = scene.getYearEnd();

		// Un aller qui rentre à temps, quelle que soit sa saison
		const isShort = trips => (trip, index) => trip.to > 0 && played.isBackInTime(trips, index, played.getWeek(trip).start + 21, 1);
		const { trips } = TownPeople.PUSHERS.map(role => people[role]).find(({ trips }) => trips.some(isShort(trips)));
		const index = trips.findIndex(isShort(trips));
		const shared = played.shared;

		played.shared = trips[index].start + .1;

		const week = played.getWeek(trips[index]).start;
		const { getWeek, isBackInTime, isBackBeforeLate } = played;
		const allers = TownPeople.PUSHERS.flatMap(role => people[role].trips.filter(({ to }) => to > 0));
		const otherBed = allers.filter(trip => played.getWeek(trip).bed.join() !== trip.bed.join()).length;

		// Le calendrier au bout, aucun aller ne part, même à sa saison et rentré à temps
		played.getWeek = () => ({ start: yearEnd });
		played.isBackInTime = () => true;

		const ended = played.isGoing(trips, index, trips[index].start - .05, yearEnd, 1, true);
		const before = played.isGoing(trips, index, trips[index].start - .05, yearEnd - 1, 1, true);

		played.getWeek = getWeek;
		played.isBackInTime = isBackInTime;

		const firstLate = played.isGoing(trips, index, trips[index].start - .05, week + 21, 1, false);
		const firstBound = played.isGoing(trips, index, trips[index].start - .05, week + 59, 1, false);
		const firstBeyond = played.isGoing(trips, index, trips[index].start - .05, week + 61, 1, false);

		played.isBackBeforeLate = () => false;

		const firstRefused = played.isGoing(trips, index, trips[index].start - .05, week, 1, false);

		played.isBackBeforeLate = isBackBeforeLate;

		const read = { otherBed, ended, before, firstLate, firstBound, firstBeyond, firstRefused, crossed: played.isGoing(trips, index, trips[index].start - .05, week, 1, true), refused: played.isGoing(trips, index, trips[index].start, week, 1, true), late: played.isGoing(trips, index, trips[index].start - .05, week + 21, 1, true), season: played.isGoing(trips, index, trips[index].start - .05, week + 19, 1, true) };

		played.shared = shared;

		return read;

	})();

	// La lecture qui quitte x1 à l'instant où un aller part, ou en plein aller : celui qui part ne se prend que s'il rentre à temps,
	// celui qui est en route se finit, quelle que soit sa durée
	const leaving = (() => {

		const allers = TownPeople.PUSHERS.flatMap(role => people[role].trips.flatMap((trip, index) => (trip.to > 0) ? [{ role, trip, index }] : []));
		const isBack = ({ role, trip, index }) => played.isBackBeforeLate(people[role].trips, index, trip.start, 2);
		const read = ({ role, trip, index }, shift) => {
			start(trip.start + shift, 2);
			frame();
			const { walk, walked } = played.pushers.find(pusher => pusher.role === role);
			return { start: trip.start, walk, walked, index };
		};
		const isFollowing = ({ role, trip }) => people[role].trips.some(other => other.to > 0 && other.start < trip.start);
		const refused = allers.find(aller => isBack(aller) === false);

		const following = allers.find(isFollowing);
		const opening = allers.find(aller => isFollowing(aller) === false && aller.trip.start > 1);

		return { taken: read(allers.find(isBack), 0), refused: read(refused, 0), walking: read(refused, 1), played: read(following, -.5), unplayed: read(opening, -.5) };

	})();

	// Une lecture au bout : le calendrier à sa fin, les mobiles finissent leur mois et la clôture, s'il y en a une, garde sa durée de x1
	const finishing = target => {

		const reading = reader(target);
		const clocks = target.played;
		const year = target.getYearEnd();

		reading.start(year - 30, 2);

		let framesToYearEnd = 0;

		while(target.time < year) {
			reading.frame();
			framesToYearEnd++;
		}

		let framesToEnd = 0;

		while(target.time < target.getEnd()) {
			reading.frame();
			framesToEnd++;
		}

		const atEnd = clocks.at(quay, year);
		let framesAfterEnd = 0;

		while(clocks.at(quay, year) < year && framesAfterEnd < 800) {
			reading.frame();
			framesAfterEnd++;
		}

		return { closes: target.closes, stopped: target.time === year, closing: (target.getEnd() - year) / FRAME, framesToYearEnd, framesToEnd, atEnd, year, framesAfterEnd, finished: clocks.at(quay, year) };

	};

	const finish = finishing(scene);
	const unclosed = finishing(await mount(equipped([0, 1, 2]), [plan()], true, [], false));

	// Sans plan : les équipiers au champ dessiné, puis ni champ, ni tracteur, ni étalage. Une vitesse peut changer en plein tour :
	// `first` jusqu'à ce qu'un équipier soit au milieu du sien, passée la première demi-minute, puis `second`
	const bare = async (plans, selling, schedules) => {

		const target = await mount([], plans, selling);
		const { people: { people: list } } = target;
		const roles = Object.keys(list);

		const play = ([first, second]) => {

			const before = {};
			const lapAtEnd = {};
			let [faster, lag, relaunched, changed] = [0, 0, 0, null];

			// La part déjà faite du tour de l'équipier qui sert de repère, entre 0 et 1, ou -1 s'il n'est dans aucun
			const getLapPart = () => {

				const role = roles.find(role => list[role].laps !== undefined);

				if(role === undefined) {
					return -1;
				}

				const { laps } = list[role];
				const time = target.played.at(role, target.time);
				const lap = laps.findLastIndex(start => start <= time);

				return (lap >= 0 && lap + 1 < laps.length) ? (time - laps[lap]) / (laps[lap + 1] - laps[lap]) : -1;

			};

			const wall = replay(target, wall => {

				if(changed === null && wall > 30 && Math.abs(getLapPart() - .5) < .1) {
					changed = getLapPart();
				}

				return (changed === null) ? first : second;

			}, (wall, year) => {

				for(const role of roles) {
					const [x, z] = placeIn(target, role, target.played.at(role, year));
					faster += (before[role] !== undefined && Math.hypot(x - before[role][0], z - before[role][1]) / STEP > 10) ? 1 : 0;
					before[role] = [x, z];
				}

				if(target.played.aligned) {
					return;
				}

				for(const { role, time, lap } of target.played.pickers) {

					if(target.time < target.getYearEnd()) {
						lag = Math.max(lag, year - time);
					} else {
						relaunched += (lapAtEnd[role] !== undefined && lapAtEnd[role] !== lap && lap < list[role].laps.length) ? 1 : 0;
						lapAtEnd[role] = lap;
					}

				}

			});

			const pickers = target.played.pickers;

			return { first, second, wall, faster, lag, relaunched, changed, stopped: pickers.filter(({ role, lap }) => lap === list[role].laps.length).length };

		};

		const runs = schedules.map(play);
		const { pickers, pushers } = target.played;

		return {
			runs,
			lap: (pickers.length === 0) ? 0 : list[pickers[0].role].laps[1] - list[pickers[0].role].laps[0],
			pickers: pickers.length,
			pushers: pushers.length,
			tractor: target.vehicles.vehicles[TownVehicles.TRACTOR] !== undefined,
			van: target.vehicles.vehicles[van] !== undefined,
			yearEnd: target.getYearEnd()
		};

	};

	const drawn = await bare(undefined, true, [[2, 2], [1.5, 1.5], [2, 1], [1, 2], [2, 1.5], [1.5, 2]]);
	const empty = await bare([], false, [[2, 2]]);

	// Le contrat du retour à x1, à chaque mois de l'année et à plusieurs instants du mois. Une pièce ne se lit qu'aux ruptures de
	// l'horloge du quai, seuls instants où elle pourrait être coupée
	const returning = target => {

		const { played, coins: { trips }, people: { people: list } } = target;
		const flying = rolled => trips.filter(({ start, route: { duration } }) => start <= rolled && rolled - start < duration);
		const result = { runs: 0, waited: 0, late: [], grew: 0, cut: 0, surged: 0, strays: 0 };

		for(const factor of [2, 1.5]) {
			for(let month = 0; month < target.treasury.months; month++) {
				for(const part of [1, 7, 14, 19.5]) {

					const change = (month * TownScene.MONTH + part) / factor;
					let [rolledBefore, lagBefore, monthBefore, reached] = [null, null, null, false];

					replay(target, wall => (wall < change) ? factor : 1, (wall, year) => {

						if(played.aligned) {
							return;
						}

						const rolled = played.at(quay, year);
						const lag = year - rolled;

						if(rolledBefore !== null && Math.abs(rolled - rolledBefore) > STEP * 1.5) {
							const [before, after] = [flying(rolledBefore), flying(rolled)];
							result.cut += before.filter(trip => after.includes(trip) === false).length;
							result.surged += after.filter(trip => before.includes(trip) === false && rolled - trip.start > 2 * STEP).length;
						}

						rolledBefore = rolled;

						if(wall < change) {
							return;
						}

						if(reached === false && monthBefore !== null && played.quay.month !== monthBefore) {
							reached = true;
							result.waited = Math.max(result.waited, wall - change);
						}

						if(reached && lag > 20 + 1e-6) {
							result.late.push([factor, change, Math.round(wall * 100) / 100, Math.round(lag * 100) / 100]);
						}

						if(reached === false && lagBefore !== null && lag > lagBefore + 1e-6) {
							result.grew++;
						}

						[lagBefore, monthBefore] = [lag, played.quay.month];

						for(const { role, walk, time } of played.pushers) {
							if(walk === -1) {
								const { x, z } = TownPeople.placeAt(list[role], time);
								result.strays += (x !== list[role].at[0] || z !== list[role].at[1]) ? 1 : 0;
							}
						}

					});

					result.runs++;

				}
			}
		}

		result.late = result.late.slice(0, 5);

		return result;

	};

	// Les mois sont tous attendus ailleurs, le temps d'une lecture : c'est la seule façon d'éprouver la comparaison, un plan rendant
	// chaque mobile du quai à sa place avant la fin de son mois
	const parted = [];
	const { played: palletPlayed } = palletScene;
	const arrivals = palletPlayed.arrivals;

	palletPlayed.arrivals = arrivals.map((_, month) => String(month));
	replay(palletScene, wall => (wall < 90) ? 2 : 1, (wall, year) => {
		if(wall >= 90 && year < palletScene.getYearEnd() && palletPlayed.quay.month !== parted.at(-1)) {
			parted.push(palletPlayed.quay.month);
		}
	});
	palletPlayed.arrivals = arrivals;

	const returns = {
		"équipements seuls": returning(scene),
		"équipements et palettes": returning(palletScene),
		"un seul équipement, livraisons groupées": returning(await mount(equipped([5]), [plan()], true, [0, 1, 2, 7, 8])),
		"livraisons alternées": returning(await mount(equipped([0, 1, 2, 4, 8]), [plan()], true, [3, 5, 6, 7, 9])),
		"livraisons en début et fin d'année": returning(await mount(equipped([0, 1, 4, 5, 6, 7, 8, 9]), [plan()], true, [2, 3, 10, 11])),
		"sans plan": returning(await mount([], [], true))
	};

	const towedScene = await mount(equipped([3, 5, 8]), undefined, true);
	const towed = { drawn: 0, apart: 0, wrong: 0 };

	for(const factor of [2, 1.5]) {
		replay(towedScene, () => factor, (wall, year) => {

			const tractor = towedScene.vehicles.vehicles[TownVehicles.TRACTOR];
			const drawnTrailer = TownVehicles.isTowing(tractor, towedScene.played.at(TownVehicles.TRACTOR, year));
			const blocking = towedScene.vehicles.getSolids(year).some(({ key, index }) => key === TownVehicles.TRACTOR && index === 1);

			towed.drawn += drawnTrailer ? 1 : 0;
			towed.apart += (drawnTrailer !== TownVehicles.isTowing(tractor, year)) ? 1 : 0;
			towed.wrong += (drawnTrailer !== blocking) ? 1 : 0;

		});
	}

	// Le mois de chaque groupe ne dépend pas du pas d'image : une lecture menée comme `frame()` la mène, dont la première image
	// n'avance pas le calendrier, à des pas réguliers, irréguliers et arrondis à 0,1 ms comme l'horodatage d'une image de Chrome
	const getPace = (kind, rate) => {

		let [now, ideal, count, seed] = [1000, 1003.7, 0, rate * 7919 + 1];

		const random = () => {
			seed = (seed * 1103515245 + 12345) % 2147483648;
			return seed / 2147483648;
		};

		return () => {

			if(kind === 'fixed') {
				now += 1000 / rate;
			}

			if(kind === 'rounded') {
				count++;
				now = Math.round((ideal + count * 1000 / rate) * 10) / 10;
			}

			if(kind === 'irregular') {
				now += (1 + .6 * (random() - .5)) * 1000 / rate;
			}

			if(kind === 'irregularRounded') {
				ideal += (1 + .6 * (random() - .5)) * 1000 / rate;
				now = Math.round(ideal * 10) / 10;
			}

			return now;

		};

	};

	const PACES = [['fixed', 20], ['fixed', 60], ['rounded', 60], ['rounded', 30], ['rounded', 20], ['rounded', 15], ['irregular', 60], ['irregular', 15], ['irregularRounded', 30]];

	const playAt = (target, start, getFactor, next, visit = () => {}, isPaused = () => false) => {

		const { played: clocks } = target;
		const end = target.getEnd();
		const yearEnd = target.getYearEnd();
		let [last, wall, first] = [next(), 0, true];

		target.time = start;
		clocks.watch(start);

		while(wall < 900 && (clocks.aligned || clocks.clocks.some(({ month }) => month < clocks.months))) {

			const now = next();
			const seconds = Math.min(TownScene.FRAME_LONGEST, (now - last) / 1000);
			const factor = getFactor(wall);
			const paused = isPaused(wall);

			last = now;
			wall += seconds;

			if(first === false && paused === false) {
				target.time = Math.min(target.time + seconds * ((target.time >= yearEnd) ? 1 : factor), end);
			}

			first = paused;
			target.speed = { factor };
			target.playing = (paused === false && target.time < end);
			clocks.tick(now);
			visit();

		}

	};

	const monthsByPace = [];

	for(const [name, target] of [['scene', scene], ['palletScene', palletScene]]) {

		for(const factor of [1.5, 2]) {

			for(const start of [0, 20, 19.999999, 99.999999]) {

				const results = {};

				for(const [kind, rate] of PACES) {

					const played = new Map();

					playAt(target, start, () => factor, getPace(kind, rate), () => {

						for(const clock of target.played.clocks) {

							const months = played.get(clock) ?? [];

							if(months.at(-1) !== clock.month) {
								months.push(clock.month);
							}

							played.set(clock, months);

						}

					});

					results[kind + rate] = [...played.values()].map(months => months.join()).join(' / ');

				}

				monthsByPace.push({ name, factor, start, results });

			}

		}

	}

	// L'instant que `choose()` reçoit, à chaque passage, face au calendrier de cette image
	const edges = [
		[1.5, () => 1.5],
		[2, () => 2],
		['x2 puis x1,5', wall => (wall < 35) ? 2 : 1.5],
		['x1,5 puis x2', wall => (wall < 35) ? 1.5 : 2],
		['x2, x1 puis x2', wall => (wall < 35) ? 2 : ((wall < 70) ? 1 : 2)]
	].map(([label, getFactor]) => {

		const { played } = scene;
		const choose = played.choose;
		const result = { label, passages: 0, gap: 0, ahead: 0, atX1: 0, past: 0 };

		played.choose = function(clock, time, factor) {

			result.passages++;

			if(scene.time < scene.getYearEnd()) {
				result.gap = Math.max(result.gap, Math.abs(time - scene.time));
				result.ahead = Math.max(result.ahead, time - scene.time);
			}

			if(factor === 1) {
				result.atX1 = Math.max(result.atX1, Math.abs(time - scene.time));
			}

			result.past = Math.max(result.past, time - scene.getEnd());

			return choose.call(this, clock, time, factor);

		};

		playAt(scene, 0, getFactor, getPace('fixed', 20));

		delete played.choose;

		return result;

	});

	// Les instants d'une lecture interrompue au milieu d'un mois sont ceux de la même lecture sans pause
	const getInstants = (factor, isPaused) => {

		const { played } = scene;
		const choose = played.choose;
		const instants = [];

		played.choose = function(clock, time, factor) {

			if(clock === played.clocks[0]) {
				instants.push(time);
			}

			return choose.call(this, clock, time, factor);

		};

		playAt(scene, 0, () => factor, getPace('fixed', 20), () => {}, isPaused);

		delete played.choose;

		return instants;

	};

	const pauses = [1.5, 2].map(factor => {

		const instants = getInstants(factor, () => false);
		const interrupted = getInstants(factor, wall => wall >= 27.5 && wall < 33);

		return { label: 'x' + factor, count: instants.length, same: JSON.stringify(instants) === JSON.stringify(interrupted) };

	});

	// Des rôles qui n'ont qu'un mois pour paraitre : l'acheteur dont l'unique sortie tombe le mois qui vend le plus, l'équipement seul
	// dans l'année. Chacun de ces mois se saute à l'une des vitesses depuis l'un de ces départs
	const rareSold = month => months.map((_, index) => (index === month) ? 60000 : 5000);
	const rareScenes = [
		['une sortie en novembre', await mount([], [plan()], true, [], true, rareSold(10))],
		['une sortie en septembre', await mount([], [plan()], true, [], true, rareSold(8))],
		['une sortie en juin', await mount([], [plan()], true, [], true, rareSold(5))],
		['un équipement en décembre', await mount(equipped([11]), [plan()])]
	];
	const rare = [];

	for(const [name, target] of rareScenes) {

		const { people: { people }, vehicles: { vehicles } } = target;
		const once = TownPeople.CUSTOMERS.filter(role => people[role].outings.length === 1);
		const cargo = vehicles[TownVehicles.TRACTOR].cargo.filter(({ equipment }) => equipment);
		const lost = new Map();

		for(const factor of [1.5, 2]) {

			for(const start of [0, 20, 25]) {

				for(const [kind, rate] of [['fixed', 20], ['rounded', 30], ['irregular', 60], ['irregularRounded', 15]]) {

					const waiting = new Map([
						...once.filter(role => people[role].outings[0][0] > start + 1).map(role => [role, people[role].outings[0][0]]),
						...cargo.map(({ appear }, index) => ['équipement ' + index, appear])
					]);
					const before = new Map();

					playAt(target, start, () => factor, getPace(kind, rate), () => {

						const { played } = target;
						const year = Math.min(target.time, target.getYearEnd());

						if(played.aligned) {
							return;
						}

						for(const [key, time] of waiting) {

							const clockKey = key.startsWith('équipement') ? TownVehicles.TRACTOR : key;
							const at = played.at(clockKey, year);

							if(before.has(key) && before.get(key) <= time && time <= at && at - before.get(key) < .5) {
								waiting.delete(key);
							}

							before.set(key, at);

						}

					});

					if(waiting.size > 0) {
						lost.set('x' + factor + ' depuis ' + start + ' s à ' + kind + rate, [...waiting.keys()]);
					}

				}

			}

		}

		rare.push({ name, once: once.length, cargo: cargo.length, lost: Object.fromEntries(lost) });

	}

	// Un dû à deux mois, février et décembre : ce qui le borne, le mois de départ qui ne le tient pas, le mois joué à x1 qui le tient
	const dueScene = await mount(equipped([1, 11]), [plan()]);
	const duePlayed = dueScene.played;

	duePlayed.seen = 39.999999;
	duePlayed.start(2);

	const dueClock = duePlayed.quay;
	const dueHeld = { departureMonth: dueClock.month, departure: duePlayed.getLimit(dueClock, 2) };

	dueClock.month = 11;
	dueHeld.pastLast = duePlayed.getLimit(dueClock, 2) === Infinity;
	dueClock.month = 0;
	duePlayed.choose(dueClock, 25, 1);
	dueHeld.chosen = dueClock.month;
	dueClock.month = 2;
	dueHeld.afterX1 = duePlayed.getLimit(dueClock, 2) === Infinity;

	// Le mois d'un dû se lit au pas qui suit assez finement les gestes : plus large, un geste qui finit tombe dans le mois d'après
	const dueSampled = { roles: 0, wrong: [] };

	for(const [name, target] of rareScenes) {

		const { played, people: { people } } = target;

		played.build();

		for(const role of TownPeople.CUSTOMERS.filter(role => people[role] !== undefined)) {

			const fine = new Set();
			let before = played.getState(role, 0);

			for(let time = STEP; time < played.yearEnd; time += STEP) {

				const state = played.getState(role, time);

				if(state !== before) {
					fine.add(Math.floor(time / TownScene.MONTH));
				}

				before = state;

			}

			const { months: read } = played.getDue(role);

			dueSampled.roles++;

			if(JSON.stringify(read) !== JSON.stringify([...fine])) {
				dueSampled.wrong.push({ name, role, read, fine: [...fine] });
			}

		}

	}

	// Cliqué sur la fin du premier mois d'un dû qui en a un autre, le rôle n'a rien montré : le geste du second mois reste à voir.
	// Chacun de ces seconds mois se saute si le mois cliqué tient le dû : à x1,5 et x2 pour les ventes, à x2 pour un équipement en
	// février et en décembre, à x1,5 pour un équipement en septembre et en décembre
	const clicked = { lost: [], market: 0, equipments: 0 };
	const clickedScenes = [
		['deux mois de vente', await mount([], [plan()], true, [], true, months.map((_, index) => [5, 8].includes(index) ? 60000 : 5000))],
		['un équipement en février et en décembre', await mount(equipped([1, 11]), [plan()])],
		['un équipement en septembre et en décembre', await mount(equipped([8, 11]), [plan()])]
	];

	for(const [name, target] of clickedScenes) {

		const { played, people: { people }, vehicles: { vehicles } } = target;

		played.build();

		const duesPlayed = [
			...TownPeople.CUSTOMERS.filter(role => people[role] !== undefined).map(role => ({ role, dueMonths: played.getDue(role).months })).filter(({ dueMonths }) => dueMonths.length === 2),
			...played.quay.dues.filter(({ months: dueMonths }) => dueMonths.length === 2).map(due => ({ role: TownVehicles.TRACTOR, dueMonths: due.months }))
		];

		for(const { role, dueMonths } of duesPlayed) {

			if(role === TownVehicles.TRACTOR) {
				clicked.equipments++;
			} else {
				clicked.market++;
			}

			// Le geste et non son mois : `at()` atteint tout mois à la fin de l'année, un geste sauté compris
			const gesture = (role === TownVehicles.TRACTOR) ? vehicles[role].cargo.filter(({ equipment }) => equipment).at(-1).appear : people[role].outings.at(-1)[0];

			for(const factor of [1.5, 2]) {

				for(const [kind, rate] of [['fixed', 20], ['rounded', 30], ['irregular', 60], ['irregularRounded', 15]]) {

					let [seen, before] = [false, undefined];

					playAt(target, (dueMonths[0] + 1) * TownScene.MONTH - .000001, () => factor, getPace(kind, rate), () => {

						if(target.played.aligned) {
							return;
						}

						const at = target.played.at(role, Math.min(target.time, target.getYearEnd()));

						if(before !== undefined && before <= gesture && gesture <= at && at - before < .5) {
							seen = true;
						}

						before = at;

					});

					if(seen === false) {
						clicked.lost.push(name + ', ' + role + ', x' + factor + ' à ' + kind + rate);
					}

				}

			}

		}

	}

	process.stdout.write(JSON.stringify({
		step: STEP,
		months: monthsByPace,
		edges,
		pauses,
		rare,
		dueHeld,
		dueSampled,
		clicked,
		studied,
		studiedPallet,
		stall,
		reading: { aligned: readingAligned, far: [...new Set(readingFar)], past: pastX1 },
		frames: { ...frames, far: [...new Set(frames.far)] },
		paused,
		jumped,
		coinsAtQuay,
		yielding,
		going,
		leaving,
		finish,
		unclosed,
		drawn,
		empty,
		returning: returns,
		parted,
		towed
	}));

})().catch(error => {
	process.stderr.write(error.stack + "\n");
	process.exit(1);
});

JS;

}
?>
