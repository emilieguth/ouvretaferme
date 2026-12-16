<?php
namespace editor;

/**
 * L'agrandissement d'une image (`EditorZoom`, zoom.js) : ce qu'il ouvre, ses voisines, sa fermeture, et la page
 * qu'il tient derrière lui tant qu'il est le dernier de la pile de `Lime.getZIndex()`.
 *
 * zoom.js tourne dans node sur un DOM factice, réduit à ce qu'il touche : c'est son code qui s'exécute, et non
 * une relecture du source. La page porte une figure de cinq images, dont une à lien sans `data-zoom` et une
 * masquée, une seconde figure, une image seule hors de toute figure et un bloc déjà inerte. Une troisième figure
 * porte trois photos comme les rend `gallery\PhotoUi::getList()`, des liens vers l'original sous `target="_blank"`,
 * dont une avec son libellé, sa légende et ses gestes, une avec ses gestes seuls et une sans rien.
 *
 * Lancement : dev/test package=editor file=Zoom
 */
class ZoomTest extends \Test {

	public function testAClickOpensTheImageAboveThePage(): void {

		$result = $this->play('
			observed.click = click(b).defaultPrevented;
			observed.before = state();
			loadAll();
			observed.after = state();
			EditorZoom.open(f);
			observed.again = [body.qsa(".editor-zoom").length, state().name];
		');

		$this->assertTrue($result['click'], 'le clic ne va pas plus loin que l\'agrandi');
		$this->assertEquals(TRUE, $result['before']['open'], 'l\'agrandi est ouvert');
		$this->assertTrue($result['before']['zIndex'] > 1100, 'il prend son rang dans la pile de Lime.getZIndex()');
		$this->assertEquals('Serre en mai', $result['before']['label'], 'le libellé est celui de l\'image');
		$this->assertTrue($result['before']['captionHidden'], 'une image sans légende n\'en montre pas');
		$this->assertEquals('/editor/500/b.jpg', $result['before']['src'], 'l\'image de la page se montre d\'abord');
		$this->assertEquals('/editor/1000/b.jpg', $result['after']['src'], 'puis l\'agrandie une fois chargée');
		$this->assertEquals('1500px', $result['after']['natural'], 'sa largeur propre borne l\'agrandi');
		$this->assertEquals([1, 'f'], $result['again'], 'un second agrandi remplace le premier, qu\'un panneau peut cacher');
		$this->assertEquals('close', $result['before']['focus'], 'le focus va au bouton de fermeture');

	}

	public function testTheCopyLosesWhatMadeTheElementAct(): void {

		$result = $this->play('
			click(b);
			observed.copy = state().copy;
		');

		$this->assertEquals('<div class="editor-image editor-zoom-copy"><img src="/editor/500/b.jpg" class="editor-zoom-picture"></img><div class="editor-image-title"></div></div>', $result['copy'], 'ni identifiant, ni data-zoom, ni tabindex, ni script, ni srcset, ni chargement différé');

	}

	public function testTheNeighboursAreTheVisibleImagesOfTheFigure(): void {

		$result = $this->play('
			click(a);
			observed.steps = [state()];
			["ArrowRight", "ArrowRight", "ArrowRight"].forEach(name => {
				observed.keys.push(key(name).defaultPrevented);
				observed.steps.push(state());
			});
		');

		$this->assertEquals(['a', 'b', 'c', 'c'], array_map(fn($step) => $step['name'], $result['steps']), 'la figure passe d\'une image à la suivante, sans l\'image à lien ni la masquée, et la flèche s\'arrête à la dernière');
		$this->assertEquals([FALSE, TRUE], [$result['steps'][0]['previous'], $result['steps'][0]['next']], 'la première n\'a pas de flèche vers l\'arrière');
		$this->assertEquals([TRUE, FALSE], [$result['steps'][2]['previous'], $result['steps'][2]['next']], 'la dernière n\'a pas de flèche vers l\'avant');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['keys'], 'les flèches du clavier ne font pas défiler la page');

	}

	public function testThereIsNoLoopBackwards(): void {

		$result = $this->play('
			click(a);
			key("ArrowLeft");
			observed.after = state();
		');

		$this->assertEquals([TRUE, 'a'], [$result['after']['open'], $result['after']['name']], 'la flèche avant la première ne fait rien, sans boucler sur la dernière ni fermer');

	}

	public function testTheButtonsAndTheImageMove(): void {

		$result = $this->play('
			click(a);
			clickIn(".editor-zoom-next");
			observed.steps.push(state().name);
			clickIn(".editor-zoom-previous");
			observed.steps.push(state().name);
			clickIn(".editor-zoom-picture");
			observed.steps.push(state().name);
			observed.cursor = state().imageNext;
			clickIn(".editor-zoom-picture");
			clickIn(".editor-zoom-picture");
			observed.steps.push(state().name);
			click(a);
			clickIn(".editor-zoom-label");
			observed.steps.push(state().name);
			click(a);
			clickIn(".editor-zoom-close");
			observed.steps.push(state().name);
		');

		$this->assertEquals(['b', 'a', 'b', NULL, NULL, NULL], $result['steps'], 'suivante, précédente, clic sur l\'image vers la suivante jusqu\'à fermer après la dernière ; un clic à côté de l\'image ferme, la croix aussi');
		$this->assertTrue($result['cursor'], 'l\'image annonce la suivante tant qu\'il y en a une');

	}

	/**
	 * Une image que la page ne montre pas, ouverte par script pour la copie qui la montre ailleurs, comme le
	 * lecteur d'une leçon (`LearningReader`) : ses voisines sont toutes celles de sa figure, et le focus revient
	 * à la copie.
	 */
	public function testAnElementWithoutBoxHasAllTheNeighboursOfItsContainer(): void {

		$result = $this->play('
			const copy = new Element("a", {href: "/editor/1000/e.jpg"});
			copy.name = "copy";
			main.append(copy);
			EditorZoom.open(e, copy);
			observed.opened = state();
			["ArrowLeft", "ArrowLeft", "ArrowLeft", "ArrowRight", "ArrowRight", "ArrowRight", "ArrowRight"].forEach(name => {
				key(name);
				observed.steps.push(state().name);
			});
			observed.closed = escape();
			observed.after = state();
		');

		$this->assertEquals(['e', TRUE, TRUE], [$result['opened']['name'], $result['opened']['previous'], $result['opened']['next']], 'l\'image s\'ouvre à son rang dans sa figure, entre deux voisines');
		$this->assertEquals(['b', 'a', 'a', 'b', 'e', 'c', 'c'], $result['steps'], 'ses voisines sont toutes les images de la figure, affichées ou non, sans l\'image à lien, et les flèches s\'arrêtent aux bornes');
		$this->assertTrue($result['closed'], 'Échap ferme l\'agrandi');
		$this->assertEquals([FALSE, 'copy'], [$result['after']['open'], $result['after']['focus']], 'le focus revient à la copie qui a ouvert, même après un passage aux voisines');

	}

	/**
	 * Une section porte les captures de ses étapes et, dans un texte, une figure qui porte ses propres
	 * images : chaque image n'a pour voisines que celles de son conteneur le plus proche, affichée ou non.
	 */
	public function testANestedContainerKeepsItsImages(): void {

		$result = $this->play('
			const first = image("first", "first");
			const last = image("last", "last");
			const inner = image("inner", "inner");
			const lost = image("lost", "lost");
			const wrapper = media(lost);
			wrapper.visible = false;
			main.append(new Element("section", {"data-zoom-neighbours": ""}, [media(first), new Element("figure", {"data-zoom-neighbours": ""}, [media(inner)]), wrapper, media(last)]));
			const shown = () => state().src.split("/").pop().replace(".jpg", "");
			EditorZoom.open(first);
			observed.first = [state().previous, state().next];
			key("ArrowRight");
			observed.steps.push(shown());
			EditorZoom.open(inner);
			observed.inner = [shown(), state().previous, state().next];
			EditorZoom.open(lost, g);
			["ArrowLeft", "ArrowRight", "ArrowRight"].forEach(name => {
				key(name);
				observed.steps.push(shown());
			});
		');

		$this->assertEquals([FALSE, TRUE], $result['first'], 'la première capture de la section a une suivante');
		$this->assertEquals(['last', 'first', 'lost', 'last'], $result['steps'], 'la suivante d\'une capture affichée est la capture suivante de la section, sans l\'image de la figure ; sans boîte, la capture a toutes celles de la section, sans l\'image de la figure non plus');
		$this->assertEquals(['inner', FALSE, FALSE], $result['inner'], 'l\'image de la figure n\'a pour voisines que celles de sa figure');

	}

	public function testAnElementWithoutBoxOutsideAContainerIsAlone(): void {

		$result = $this->play('
			const lone = image("x", "x");
			const wrapper = new Element("div", {}, [lone]);
			wrapper.visible = false;
			main.append(wrapper);
			EditorZoom.open(lone, g);
			observed.alone = state();
		');

		$this->assertEquals(['/editor/500/x.jpg', FALSE, FALSE], [$result['alone']['src'], $result['alone']['previous'], $result['alone']['next']], 'une image sans boîte hors de tout conteneur se montre seule');

	}

	/**
	 * La copie qui ouvre est dans un panneau, l'image qu'elle montre hors de lui : c'est le panneau de la copie
	 * qui porte l'agrandi.
	 */
	public function testThePanelOfTheOpenerCarriesTheZoom(): void {

		$result = $this->play('
			const copy = new Element("a", {href: "/editor/1000/e.jpg"});
			copy.name = "copy";
			const panel = openPanel([copy]);
			EditorZoom.open(e, copy);
			const above = openPanel();
			closePanel(above);
			observed.kept = state().open;
			panel.style.zIndex = String(Lime.getZIndex());
			fire("panelAfterShow", panel);
			observed.zIndex = state().zIndex - panel.style.zIndex;
			closePanel(panel);
			observed.after = state();
		');

		$this->assertTrue($result['kept'], 'un autre panneau qui se ferme laisse l\'agrandi');
		$this->assertTrue($result['zIndex'] > 0, 'l\'agrandi reprend sa place au-dessus du panneau de la copie');
		$this->assertEquals([FALSE, ['frozen']], [$result['after']['open'], $result['after']['inert']], 'et part avec lui, en rendant la page');

	}

	public function testALinkCarriesTheZoomedImageInItsAddress(): void {

		$result = $this->play('
			observed.prevented = click(h).defaultPrevented;
			observed.before = state();
			loadAll();
			observed.after = state();
		');

		$this->assertTrue($result['prevented'], 'le lien ne s\'ouvre pas sous l\'agrandi');
		$this->assertEquals(['/editor/500/h.jpg', ''], [$result['before']['src'], $result['before']['natural']], 'une image pas encore chargée ne donne pas de largeur propre');
		$this->assertEquals(['/editor/1000/h.jpg', '1500px'], [$result['after']['src'], $result['after']['natural']], 'sans adresse dans data-zoom, l\'agrandie est celle du lien');

	}

	public function testAnImageOutsideAFigureIsAlone(): void {

		$result = $this->play('
			click(g);
			observed.alone = state();
			EditorZoom.close();
			click(f);
			key("ArrowLeft");
			observed.second = state();
		');

		$this->assertEquals([FALSE, FALSE], [$result['alone']['previous'], $result['alone']['next']], 'une image hors de toute figure n\'a pas de voisine');
		$this->assertEquals([TRUE, 'f', FALSE], [$result['second']['open'], $result['second']['name'], $result['second']['previous']], 'la seconde figure ne mène pas aux images de la première');

	}

	public function testEscapeClosesThroughLimeAndGivesTheFocusBack(): void {

		$result = $this->play('
			click(b);
			observed.closed = escape();
			observed.after = state();
			observed.again = escape();
		');

		$this->assertTrue($result['closed'], 'Échap passe par Lime.Escape, qui retient l\'appui');
		$this->assertEquals(FALSE, $result['after']['open'], 'et ferme l\'agrandi');
		$this->assertEquals('b', $result['after']['focus'], 'le focus revient à l\'image qui a ouvert');
		$this->assertFalse($result['again'], 'l\'appui suivant revient à la page');

	}

	public function testThePageBehindIsHeld(): void {

		$result = $this->play('
			click(b);
			observed.inert = state().inert;
			observed.scroll = body.classList.contains("editor-zoom-open");
			observed.oneFinger = touchmove(1);
			observed.twoFingers = touchmove(2);
			EditorZoom.close();
			observed.after = state().inert;
			observed.scrollAfter = body.classList.contains("editor-zoom-open");
		');

		$this->assertEquals(['main', 'header', 'frozen'], $result['inert'], 'le reste de la page est inerte, l\'agrandi non');
		$this->assertTrue($result['scroll'], 'la page ne défile plus, ni par la molette ni par sa barre');
		$this->assertEquals([TRUE, FALSE], [$result['oneFinger'], $result['twoFingers']], 'un doigt ne fait plus défiler la page, deux l\'agrandissent toujours');
		$this->assertEquals(['frozen'], $result['after'], 'à la fermeture, seul reste inerte ce qui l\'était avant');
		$this->assertFalse($result['scrollAfter'], 'et la page défile de nouveau');

	}

	public function testAPanelOpenedAboveKeepsThePage(): void {

		$result = $this->play('
			click(a);
			const panel = openPanel();
			observed.inert = state().inert;
			observed.escape = escape();
			observed.key = key("ArrowRight").defaultPrevented;
			observed.during = state();
			observed.scroll = body.classList.contains("editor-zoom-open");
			closePanel(panel);
			observed.after = state().inert;
		');

		$this->assertFalse($result['scroll'], 'le panneau ouvert au-dessus défile');
		$this->assertEquals(['frozen'], $result['inert'], 'un panneau ouvert au-dessus de l\'agrandi n\'est pas inerte, ni la page, qui garde ce qu\'elle avait d\'inerte');
		$this->assertFalse($result['escape'], 'Échap revient au panneau, qui se ferme en premier');
		$this->assertFalse($result['key'], 'les flèches du clavier reviennent au panneau');
		$this->assertEquals(['a', TRUE], [$result['during']['name'], $result['during']['open']], 'l\'agrandi reste ouvert dessous, sur la même image');
		$this->assertEquals(['main', 'header', 'frozen'], $result['after'], 'le panneau fermé, la page redevient inerte');

	}

	public function testAZoomOpenedFromAPanelGoesAboveIt(): void {

		$result = $this->play('
			const panel = openPanel();
			click(b);
			observed.zIndex = state().zIndex - panel.style.zIndex;
			observed.inert = state().inert;
			observed.escape = escape();
		');

		$this->assertTrue($result['zIndex'] > 0, 'l\'agrandi passe au-dessus du panneau ouvert avant lui');
		$this->assertEquals(['main', 'header', 'frozen', 'panel'], $result['inert'], 'le panneau dessous est inerte comme la page');
		$this->assertTrue($result['escape'], 'Échap ferme l\'agrandi d\'abord');

	}

	/**
	 * Un panneau ouvert depuis le panneau de l'agrandi se ferme : Lime remontre le premier sous un rang neuf.
	 */
	public function testThePanelOfTheZoomShownAgainKeepsItBelow(): void {

		$result = $this->play('
			const panel = openPanel([p]);
			click(p);
			const above = openPanel();
			closePanel(above);
			panel.style.zIndex = String(Lime.getZIndex());
			fire("panelAfterShow", panel);
			observed.zIndex = state().zIndex - panel.style.zIndex;
			observed.inert = state().inert;
			observed.escape = escape();
			observed.after = state();
		');

		$this->assertTrue($result['zIndex'] > 0, 'l\'agrandi reprend sa place au-dessus du panneau d\'où il est parti');
		$this->assertEquals(['main', 'header', 'frozen', 'panel'], $result['inert'], 'et la page redevient inerte');
		$this->assertTrue($result['escape'], 'Échap ferme l\'agrandi d\'abord');
		$this->assertEquals('p', $result['after']['focus'], 'et rend le focus à l\'image du panneau');

	}

	/**
	 * Le panneau qui porte l'image se ferme, par sa croix ou par le retour arrière du navigateur.
	 */
	public function testThePanelOfTheImageTakesTheZoomAway(): void {

		$result = $this->play('
			const panel = openPanel([p]);
			click(p);
			closePanel(panel);
			observed.after = state();
			observed.scroll = body.classList.contains("editor-zoom-open");
		');

		$this->assertEquals([FALSE, 'close'], [$result['after']['open'], $result['after']['focus']], 'l\'agrandi part avec le panneau de son image, sans rendre le focus à une image partie');
		$this->assertEquals(['frozen'], $result['after']['inert'], 'et rend la page');
		$this->assertFalse($result['scroll'], 'qui défile de nouveau');

	}

	/**
	 * Un panneau rechargé à la fermeture de celui qu'il a ouvert (`data-close="reload"`) se repeint, et
	 * remplace l'image.
	 */
	public function testAPanelRepaintedWithoutTheImageTakesTheZoomAway(): void {

		$result = $this->play('
			const panel = openPanel([p]);
			click(p);
			const above = openPanel();
			closePanel(above);
			fire("panelAfterPaint", above);
			observed.kept = state().open;
			panel.replaceChildren();
			fire("panelAfterPaint", panel);
			observed.after = state();
		');

		$this->assertTrue($result['kept'], 'un panneau qui se repeint sans emporter l\'image laisse l\'agrandi');
		$this->assertEquals([FALSE, 'close'], [$result['after']['open'], $result['after']['focus']], 'l\'image remplacée, l\'agrandi se ferme sans rendre le focus');

	}

	public function testAPanelWithoutZoomIsLeftAlone(): void {

		$result = $this->play('
			observed.error = null;
			try {
				const panel = openPanel([p]);
				fire("panelAfterPaint", panel);
				closePanel(panel);
			} catch(e) {
				observed.error = e.message;
			}
		');

		$this->assertEquals(NULL, $result['error'], 'un panneau qui se peint et se ferme sans agrandi ouvert ne lève rien');

	}

	public function testARotationMeasuresTheCaptionAgain(): void {

		$result = $this->play('
			click(b);
			loadAll();
			observed.steps.push(body.qs(".editor-zoom").style.getPropertyValue("--editor-zoom-caption"));
			zoomPart(".editor-zoom-caption").offsetHeight = 48;
			resize();
			observed.steps.push(body.qs(".editor-zoom").style.getPropertyValue("--editor-zoom-caption"));
			escape();
			observed.error = null;
			try {
				resize();
			} catch(e) {
				observed.error = e.message;
			}
		');

		$this->assertEquals(['0px', '48px'], $result['steps'], 'la rotation du téléphone mesure de nouveau la légende de l\'image ouverte');
		$this->assertEquals(NULL, $result['error'], 'sans agrandi ouvert, la rotation ne mesure rien');

	}

	public function testADoubleClickOpensTheImageOnly(): void {

		$result = $this->play('
			click(b, {detail: 1});
			click(zoomPart(".editor-zoom-picture"), {detail: 2});
			observed.steps.push(state().name);
			click(zoomPart(".editor-zoom-picture"), {detail: 1});
			observed.steps.push(state().name);
			click(zoomPart(".editor-zoom-next"), {detail: 2});
			observed.steps.push(state().name);
			click(a, {detail: 1});
			click(zoomPart(".editor-zoom-picture"), {detail: 2});
			observed.steps.push(state().name);
		');

		$this->assertEquals(['b', 'c', NULL, 'a'], $result['steps'], 'le second clic du double-clic qui ouvre ne change pas d\'image, les clics qui suivent dans l\'agrandi si, et chaque ouverture repart de zéro');

	}

	public function testAnotherPanelShownAgainCoversTheZoom(): void {

		$result = $this->play('
			click(a);
			const panel = openPanel();
			observed.isLast = EditorZoom.isLast();
			click(b);
			observed.after = [body.qsa(".editor-zoom").length, state().name, state().zIndex > parseInt(panel.style.zIndex)];
		');

		$this->assertFalse($result['isLast'], 'un panneau qui ne porte pas l\'image recouvre l\'agrandi');
		$this->assertEquals([1, 'b', TRUE], $result['after'], 'une image ouverte ensuite remplace l\'agrandi caché, au-dessus du panneau');

	}

	public function testAModifierLetsTheElementDoWhatItDoes(): void {

		$result = $this->play('
			observed.keys = [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {button: 1}].map(init => click(b, init).defaultPrevented);
			observed.after = state();
		');

		$this->assertEquals([FALSE, FALSE, FALSE, FALSE], $result['keys'], 'Ctrl, Cmd, Maj et le bouton du milieu laissent un lien vivre');
		$this->assertEquals(FALSE, $result['after']['open'], 'sans ouvrir l\'agrandi');

	}

	public function testTheGesturesAreCopiedNextToTheCaption(): void {

		$result = $this->play('
			observed.prevented = click(q).defaultPrevented;
			observed.before = state();
			key("ArrowRight");
			observed.withoutLabel = state();
			key("ArrowRight");
			observed.withoutGestures = state();
			key("ArrowLeft");
			key("ArrowLeft");
			observed.back = state().actions;
			observed.thumbnail = [...followed];
		');

		$gestures = fn(int $id) => [['a', '/gallery/photo:update?id='.$id, 'Modifier'], ['a', '/gallery/photo:doDelete', 'Supprimer']];

		$this->assertTrue($result['prevented'], 'la vignette ouvre l\'agrandi');
		$this->assertEquals([], $result['thumbnail'], 'sans que la navigation la suive');
		$this->assertEquals([$gestures(3), FALSE], [$result['before']['actions'], $result['before']['rowHidden']], 'les gestes du template sont recopiés sur la rangée de la légende');
		$this->assertEquals('<a class="gallery-photo editor-zoom-copy"><img src="/editor/500/q.jpg" class="editor-zoom-picture"></img></a>', $result['before']['copy'], 'la copie ne garde ni l\'adresse de l\'original, ni l\'onglet, ni les gestes');
		$this->assertEquals([$gestures(4), FALSE, FALSE, TRUE], [$result['withoutLabel']['actions'], $result['withoutLabel']['captionBlockHidden'], $result['withoutLabel']['rowHidden'], $result['withoutLabel']['captionHidden']], 'chaque image a ses gestes, et sans libellé ni légende, les gestes seuls montrent leur rangée');
		$this->assertEquals([NULL, TRUE], [$result['withoutGestures']['actions'], $result['withoutGestures']['captionBlockHidden']], 'une image sans template n\'a aucun geste, et sans libellé ni légende, rien au-dessus d\'elle');
		$this->assertEquals($gestures(3), $result['back'], 'revenu sur la photo, ses gestes reviennent, sans ceux des autres');

	}

	public function testOnlyAChildTemplateCarriesGestures(): void {

		$result = $this->play('
			click(t);
			observed.after = state();
		');

		$this->assertEquals(NULL, $result['after']['actions'], 'un template posé plus bas dans l\'élément, comme le contenu qu\'il porte, ne donne aucun geste');

	}

	public function testALinkGestureIsFollowedAndCloses(): void {

		$result = $this->play('
			click(q);
			click(gesture(0));
			observed.after = state();
			observed.followed = [...followed];
			click(q, {detail: 1});
			click(gesture(0), {detail: 2});
			observed.double = state().open;
		');

		$this->assertEquals(['/gallery/photo:update?id=3'], $result['followed'], 'un clic simple sur Modifier est suivi par la navigation');
		$this->assertEquals([FALSE, 'q'], [$result['after']['open'], $result['after']['focus']], 'l\'agrandi se ferme derrière lui et rend le focus à la vignette');
		$this->assertEquals(FALSE, $result['double'], 'le second clic d\'un double-clic qui tombe sur le geste ferme aussi l\'agrandi, la navigation l\'ayant suivi');

	}

	public function testAModifierOnALinkGestureKeepsTheZoom(): void {

		$result = $this->play('
			click(q);
			observed.keys = [{ctrlKey: true}, {metaKey: true}].map(init => {
				click(gesture(0), init);
				return [state().open, state().name];
			});
			click(gesture(0), {shiftKey: true});
			observed.shift = state().open;
			observed.followed = [...followed];
		');

		$this->assertEquals([[TRUE, 'q'], [TRUE, 'q']], $result['keys'], 'Ctrl et Cmd ouvrent le lien ailleurs et laissent l\'agrandi ouvert');
		$this->assertFalse($result['shift'], 'Maj, que la navigation suit comme un clic simple, ferme l\'agrandi');
		$this->assertEquals(['/gallery/photo:update?id=3'], $result['followed'], 'seul Maj est suivi par la navigation');

	}

	public function testADataAjaxGestureKeepsTheZoom(): void {

		$result = $this->play('
			click(q);
			click(gesture(1));
			observed.after = state();
		');

		$this->assertEquals([TRUE, 'q'], [$result['after']['open'], $result['after']['name']], 'Supprimer laisse l\'agrandi ouvert sur sa photo, que la réponse fera évoluer');

	}

	public function testARemovedImageGivesWayToTheNextThenThePrevious(): void {

		$result = $this->play('
			click(r);
			vanish(r.parent);
			observed.next = state();
			vanish(s.parent);
			observed.previous = state();
			vanish(q.parent);
			observed.last = state();
		');

		$this->assertEquals(['s', TRUE, FALSE], [$result['next']['name'], $result['next']['previous'], $result['next']['next']], 'la photo montrée retirée, l\'agrandi passe à la suivante');
		$this->assertEquals(['q', FALSE, FALSE, '/gallery/photo:update?id=3'], [$result['previous']['name'], $result['previous']['previous'], $result['previous']['next'], $result['previous']['actions'][0][1] ?? NULL], 'sans suivante, à la précédente, avec ses gestes');
		$this->assertEquals([FALSE, 'close'], [$result['last']['open'], $result['last']['focus']], 'la dernière retirée, l\'agrandi se ferme, sans rendre le focus à une vignette qui part');

	}

	public function testARemovedNeighbourLeavesTheList(): void {

		$result = $this->play('
			click(q);
			vanish(header);
			observed.unrelated = state().name;
			vanish(s.parent);
			observed.after = state();
			key("ArrowRight");
			observed.right = state();
			vanish(r.parent);
			escape();
			observed.focus = state().focus;
		');

		$this->assertEquals('q', $result['unrelated'], 'un nœud qui ne porte aucune voisine ne change rien');
		$this->assertEquals(['q', TRUE], [$result['after']['name'], $result['after']['next']], 'une voisine retirée laisse la photo montrée');
		$this->assertEquals(['r', FALSE], [$result['right']['name'], $result['right']['next']], 'et quitte la liste : la flèche s\'arrête avant elle');
		$this->assertEquals('q', $result['focus'], 'la photo qui a ouvert l\'agrandi partie, le focus revient à celle qui l\'a remplacée');

	}

	public function testALinkWithoutZoomIsFollowed(): void {

		$result = $this->play('
			observed.prevented = click(d).defaultPrevented;
			observed.after = state();
		');

		$this->assertFalse($result['prevented'], 'une image porteuse d\'un lien le suit');
		$this->assertEquals(FALSE, $result['after']['open'], 'sans ouvrir l\'agrandi');

	}

	public function testEnterOpensAnElementThatIsNotALink(): void {

		$result = $this->play('
			key("Enter", b);
			observed.image = state().name;
			EditorZoom.close();
			key("Enter", h);
			observed.link = state().open;
		');

		$this->assertEquals('b', $result['image'], 'Entrée ouvre une image qui n\'est pas un lien');
		$this->assertEquals(FALSE, $result['link'], 'un lien s\'ouvre déjà à Entrée par son clic');

	}

	public function testAnImageInAnEditorDoesNotOpen(): void {

		$result = $this->play('
			const k = image("k", "k");
			main.append(new Element("div", {contenteditable: "true"}, [new Element("figure", {"data-zoom-neighbours": ""}, [media(k)])]));
			click(k);
			observed.click = state().open;
			key("Enter", k);
			observed.enter = state().open;
			EditorZoom.open(k);
			observed.script = state().open;
			click(b);
			observed.outside = state().name;
		');

		$this->assertEquals(FALSE, $result['click'] ?? NULL, 'une image sous un éditeur ne s\'agrandit pas au clic');
		$this->assertEquals(FALSE, $result['enter'] ?? NULL, 'ni à Entrée');
		$this->assertEquals(FALSE, $result['script'] ?? NULL, 'ni par script');
		$this->assertEquals('b', $result['outside'] ?? NULL, 'une image hors éditeur s\'agrandit comme avant');

	}

	public function testANavigationClosesWithoutFocus(): void {

		$result = $this->play('
			click(b);
			fire("navigation.wakeup", document);
			observed.after = state();
			fire("navigation.wakeup", document);
		');

		$this->assertEquals([FALSE, 'close'], [$result['after']['open'], $result['after']['focus']], 'une navigation ferme l\'agrandi sans rendre le focus à la page qu\'elle remplace');
		$this->assertEquals(['frozen'], $result['after']['inert'], 'et rend la page');

	}

	public function testAnOpenerGoneFromThePageGetsNoFocus(): void {

		$result = $this->play('
			click(b);
			b.remove();
			escape();
			observed.after = state();
		');

		$this->assertEquals([FALSE, 'close'], [$result['after']['open'], $result['after']['focus']], 'le focus ne va pas à une image retirée de la page');

	}

	public function testASwipeChangesTheImage(): void {

		$result = $this->play('
			click(a);
			swipe(300, 100, 200, 210);
			observed.steps.push(state().name);
			swipe(100, 300, 200, 200);
			observed.steps.push(state().name);
			swipe(200, 280, 100, 400);
			observed.steps.push(state().name);
			swipe(200, 190, 300, 300);
			observed.steps.push(state().name);
			fire("touchstart", zoomPart(".editor-zoom-image"), {touches: [{clientX: 300, clientY: 200}, {clientX: 320, clientY: 200}]});
			fire("touchend", zoomPart(".editor-zoom-image"), {changedTouches: [{clientX: 100, clientY: 200}]});
			observed.steps.push(state().name);
			fire("touchstart", zoomPart(".editor-zoom-image"), {touches: [{clientX: 300, clientY: 200}]});
			fire("touchmove", zoomPart(".editor-zoom-image"), {touches: [{clientX: 300, clientY: 200}, {clientX: 320, clientY: 200}]});
			fire("touchend", zoomPart(".editor-zoom-image"), {changedTouches: [{clientX: 100, clientY: 200}]});
			observed.steps.push(state().name);
			swipe(100, 300, 200, 200);
			observed.after = state().open;
		');

		$this->assertEquals(['b', 'a'], array_slice($result['steps'], 0, 2), 'glisser vers la gauche montre la suivante, vers la droite la précédente');
		$this->assertEquals('a', $result['steps'][2], 'un glissement vertical ne change pas d\'image');
		$this->assertEquals('a', $result['steps'][3], 'un glissement de quelques pixels non plus');
		$this->assertEquals(['a', 'a'], array_slice($result['steps'], 4), 'deux doigts agrandissent, ils ne changent pas d\'image');
		$this->assertEquals(FALSE, $result['after'], 'glisser vers la précédente depuis la première ferme, sans boucler sur la dernière');

	}

	public function testALateImageDoesNotReplaceTheShownOne(): void {

		$result = $this->play('
			click(a);
			key("ArrowRight");
			loaders[0].load();
			observed.after = state();
		');

		$this->assertEquals(['/editor/500/b.jpg', '500px'], [$result['after']['src'], $result['after']['natural']], 'l\'agrandie d\'une image quittée ne remplace pas celle qu\'on montre, ni ses mesures');

	}

	public function testANeighbourGoneFromThePageCloses(): void {

		$result = $this->play('
			click(b);
			c.remove();
			key("ArrowRight");
			observed.after = state().open;
		');

		$this->assertEquals(FALSE, $result['after'], 'une voisine retirée de la page ferme l\'agrandi au lieu de montrer une image détachée');

	}

	/**
	 * La page, puis `$gestures`. `click()`, `key()`, `touchmove()` et `swipe()` envoient leur
	 * événement comme le navigateur : écouteurs du document en capture, dont ceux de `delegateEventListener()`,
	 * puis de la cible à la racine, puis du document. `escape()` joue `Lime.Escape`, `openPanel()` et
	 * `closePanel()` ce que `Lime.Panel` pose et émet, `loadAll()` le chargement des images agrandies.
	 * `state()` relève l'agrandi. Le DOM ne connaît que les sélecteurs `balise`, `.classe`, `[attribut]` et
	 * `[attribut="valeur"]`, combinés et séparés par des virgules, et lève sur tout autre plutôt que de ne
	 * rien trouver.
	 */
	private function play(string $gestures): array {

		// La garde de l'éditeur est celle de lime.js, lue telle qu'elle est écrite
		$lime = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/lime.js');
		$start = strpos($lime, "\nfunction isUnderEditable(");
		$end = ($start === FALSE) ? FALSE : strpos($lime, "\n}\n", $start);

		if($this->assertTrue($start !== FALSE and $end !== FALSE, 'lime.js déclare isUnderEditable()') === FALSE) {
			return [];
		}

		$isUnderEditable = substr($lime, $start, $end - $start + 2);

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			class Text {

				constructor(value) {
					this.value = value;
					this.parent = null;
				}

				cloneNode() {
					return new Text(this.value);
				}

				matches() {
					return false;
				}

				get outerHTML() {
					return this.value;
				}

			}

			class Element {

				constructor(tag, attributes = {}, children = []) {
					this.tag = tag;
					this.attributes = {...attributes};
					this.children = [];
					this.parent = null;
					this.listeners = {};
					this.style = new Style();
					this.inert = false;
					this.visible = true;
					this.naturalWidth = 0;
					this.naturalHeight = 0;
					this.offsetHeight = 0;
					children.forEach(child => this.append(child));
				}

				get parentElement() {
					return (this.parent instanceof Element) ? this.parent : null;
				}

				get isConnected() {
					return this === body || (this.parent !== null && this.parent.isConnected);
				}

				get lastElementChild() {
					return this.children.filter(child => child instanceof Element).at(-1) ?? null;
				}

				get dataset() {
					const dataset = {};
					Object.entries(this.attributes)
						.filter(([name]) => name.startsWith("data-"))
						.forEach(([name, value]) => dataset[name.substring(5).replace(/-([a-z])/g, (match, letter) => letter.toUpperCase())] = value);
					return dataset;
				}

				get hidden() {
					return this.hasAttribute("hidden");
				}

				set hidden(value) {
					if(value) {
						this.attributes.hidden = "";
					} else {
						delete this.attributes.hidden;
					}
				}

				set textContent(value) {
					this.replaceChildren(new Text(value));
				}

				get textContent() {
					return this.children.map(child => (child instanceof Text) ? child.value : child.textContent).join("");
				}

				getAttribute(name) {
					return this.attributes[name] ?? null;
				}

				setAttribute(name, value) {
					this.attributes[name] = String(value);
				}

				hasAttribute(name) {
					return this.attributes[name] !== undefined;
				}

				removeAttribute(name) {
					delete this.attributes[name];
				}

				get classList() {

					const classes = () => (this.attributes.class ?? "").split(" ").filter(name => name !== "");

					return {
						add: name => this.attributes.class = [...classes().filter(other => other !== name), name].join(" "),
						remove: name => this.attributes.class = classes().filter(other => other !== name).join(" "),
						contains: name => classes().includes(name),
						toggle: (name, force) => {
							this.attributes.class = classes().filter(other => other !== name).concat(force ? [name] : []).join(" ");
						}
					};

				}

				append(child) {
					// Comme un fragment du navigateur, il pose ses enfants et non lui-même
					if(child instanceof Fragment) {
						[...child.children].forEach(node => this.append(node));
						return;
					}
					if(child.parent) {
						child.parent.children.splice(child.parent.children.indexOf(child), 1);
					}
					child.parent = this;
					this.children.push(child);
				}

				replaceChildren(...children) {
					this.children.forEach(child => child.parent = null);
					this.children = [];
					children.forEach(child => this.append(child));
				}

				remove() {
					this.parent.children.splice(this.parent.children.indexOf(this), 1);
					this.parent = null;
				}

				insertAdjacentHTML(position, html) {

					if(position !== "beforeend") {
						throw new Error("position inconnue du DOM du test : "+ position);
					}

					parse(html).forEach(child => this.append(child));

				}

				cloneNode(deep) {

					const copy = new Element(this.tag, this.attributes, deep ? this.children.map(child => child.cloneNode(true)) : []);

					copy.naturalWidth = this.naturalWidth;
					copy.naturalHeight = this.naturalHeight;

					if(this.content !== undefined) {
						copy.content = this.content.cloneNode(true);
					}

					return copy;

				}

				matches(selectors) {

					return selectors.split(",").some(selector => {

						const parts = selector.trim().match(/^([a-z]*)((?:\.[a-z-]+)*)((?:\[[a-z-]+(?:="[^"]*")?\])*)$/);

						if(parts === null) {
							throw new Error("sélecteur inconnu du DOM du test : "+ selector);
						}

						const [, tag, names, attributes] = parts;
						const classes = (this.attributes.class ?? "").split(" ");

						return (
							(tag === "" || tag === this.tag) &&
							names.split(".").filter(name => name !== "").every(name => classes.includes(name)) &&
							[...attributes.matchAll(/\[([a-z-]+)(?:="([^"]*)")?\]/g)].every(([, name, value]) => this.attributes[name] !== undefined && (value === undefined || this.attributes[name] === value))
						);

					});

				}

				contains(node) {
					for(; node instanceof Element; node = node.parent) {
						if(node === this) {
							return true;
						}
					}
					return false;
				}

				closest(selectors) {
					for(let node = this; node instanceof Element; node = node.parent) {
						if(node.matches(selectors)) {
							return node;
						}
					}
					return null;
				}

				descendants() {
					return this.children.flatMap(child => (child instanceof Element) ? [child, ...child.descendants()] : []);
				}

				qsa(selectors, each) {

					const nodes = this.descendants().filter(node => node.matches(selectors));

					if(each) {
						nodes.forEach(each);
					}

					return nodes;

				}

				qs(selectors, each) {

					const node = this.qsa(selectors)[0] ?? null;

					if(node !== null && each) {
						each(node);
					}

					return node;

				}

				getClientRects() {
					for(let node = this; node instanceof Element; node = node.parent) {
						if(node.visible === false) {
							return [];
						}
					}
					return [{}];
				}

				focus() {
					document.activeElement = this;
				}

				addEventListener(type, listener, options) {
					(this.listeners[type] ??= []).push({listener, once: options?.once === true});
				}

				get outerHTML() {
					const attributes = Object.entries(this.attributes).map(([name, value]) => " "+ name +"=\"" + value +"\"").join("");
					return "<"+ this.tag + attributes +">"+ this.children.map(child => child.outerHTML).join("") +"</"+ this.tag +">";
				}

			}

			// Le contenu du template, hors de la page
			class Fragment extends Element {

				constructor(children = []) {
					super("#fragment", {}, children);
				}

				cloneNode() {
					return new Fragment(this.children.map(child => child.cloneNode(true)));
				}

			}

			const template = children => {
				const element = new Element("template", {"data-zoom-actions": ""});
				element.content = new Fragment(children);
				return element;
			};

			class Style {

				constructor() {
					this.properties = {};
					this.zIndex = "";
				}

				setProperty(name, value) {
					this.properties[name] = String(value);
				}

				getPropertyValue(name) {
					return this.properties[name] ?? "";
				}

			}

			// Le balisage simple que zoom.js écrit : balises, attributs entre guillemets, texte
			const parse = html => {

				const root = new Element("root");
				let current = root;

				for(const [token, closing, tag, attributes] of html.matchAll(/<(\/?)([a-z]+)((?:\s+[a-z-]+(?:="[^"]*")?)*)\s*>|[^<]+/g)) {

					if(tag === undefined) {
						current.append(new Text(token));
					} else if(closing === "/") {
						current = current.parent;
					} else {
						const element = new Element(tag, Object.fromEntries([...attributes.matchAll(/([a-z-]+)(?:="([^"]*)")?/g)].map(([, name, value]) => [name, value ?? ""])));
						current.append(element);
						current = element;
					}

				}

				const children = [...root.children];
				children.forEach(child => child.parent = null);

				return children;

			};

			const loaders = [];

			class Image extends Element {

				constructor() {
					super("img");
				}

				set src(value) {
					this.attributes.src = value;
					this.load = () => {
						this.naturalWidth = 1500;
						this.naturalHeight = 1000;
						(this.listeners.load ?? []).forEach(({listener}) => listener());
					};
					loaders.push(this);
				}

			}

			const documentListeners = [];
			const windowListeners = [];

			const window = {
				addEventListener: (type, listener) => windowListeners.push({type, listener})
			};

			const resize = () => windowListeners.filter(entry => entry.type === "resize").forEach(entry => entry.listener());

			const document = {
				activeElement: null,
				addEventListener: (type, listener, options) => documentListeners.push({type, listener, capture: options === true || options?.capture === true}),
				delegateEventListener: (type, selector, listener) => documentListeners.push({
					type,
					capture: true,
					listener: e => {
						for(let target = e.target; target instanceof Element; target = target.parent) {
							if(target.matches(selector)) {
								listener.call(target, e);
							}
						}
					}
				})
			};

			// La navigation de ajax.js, réduite à ce qui décide de suivre un lien : rien sous data-ajax-navigation="never"
			// posé entre la cible et le lien, ni vers un autre onglet, ni avec Ctrl ou Cmd. Le bouton du milieu ne produit pas de click dans le navigateur :
			// le faux le saute pour tenir lieu de cet événement absent. Elle ne relève que les adresses suivies, sans annuler le clic, pour que
			// defaultPrevented reste ce que zoom.js en a fait
			const followed = [];

			document.delegateEventListener("click", "a[href]", function(e) {

				for(let node = e.target; node instanceof Element; node = node.parent) {
					if(node.getAttribute("data-ajax-navigation") === "never") {
						return;
					}
					if(node === this) {
						break;
					}
				}

				if(this.getAttribute("target") === "_blank" || e.ctrlKey || e.metaKey || e.button !== 0) {
					return;
				}

				followed.push(this.getAttribute("href"));

			});

			const fire = (type, target, init = {}) => {

				const e = {
					type, target, defaultPrevented: false, button: 0, ctrlKey: false, metaKey: false, shiftKey: false,
					preventDefault() { this.defaultPrevented = true; },
					...init
				};

				documentListeners.filter(entry => entry.type === type && entry.capture).forEach(entry => entry.listener(e));

				for(let node = target; node instanceof Element; node = node.parent) {
					const listeners = node.listeners[type] ?? [];
					node.listeners[type] = listeners.filter(entry => entry.once === false);
					listeners.forEach(entry => entry.listener.call(node, e));
				}

				documentListeners.filter(entry => entry.type === type && entry.capture === false).forEach(entry => entry.listener(e));

				return e;

			};

			const closers = [];
			let zIndex = 1100;

			const Lime = {
				getZIndex: () => zIndex += 10,
				Escape: {
					register: closer => closers.push(closer)
				},
				Asset: {
					icon: name => "<i class=\"icon-"+ name +"\"></i>"
				}
			};

			const panels = [];

			const qsa = selector => {

				if(selector !== ".panel.open:not(.closing)") {
					throw new Error("sélecteur inconnu du DOM du test : "+ selector);
				}

				return panels.filter(panel => panel.isConnected && panel.closing !== true);

			};

			const image = (name, letter, attributes = {}) => {

				const picture = new Element("img", {src: "/editor/500/"+ letter +".jpg", srcset: "/editor/500/"+ letter +".jpg 500w", sizes: "50vw", loading: "lazy"});
				picture.naturalWidth = 500;
				picture.naturalHeight = 333;

				const element = new Element("div", {id: "image-"+ letter, class: "editor-image", "data-zoom": "/editor/1000/"+ letter +".jpg", tabindex: "0", ...attributes}, [
					picture,
					new Element("div", {class: "editor-image-title"}),
					new Element("script", {}, [new Text("void 0;")])
				]);

				element.name = name;

				return element;

			};

			const media = element => new Element("div", {class: "editor-media", "data-type": "image"}, [element]);

			const a = image("a", "a");
			const b = image("b", "b", {"data-zoom-label": "Serre en mai"});
			const c = image("c", "c");
			const d = new Element("a", {class: "editor-image", href: "https://www.example.org/"}, [new Element("img", {src: "/editor/500/d.jpg"})]);
			const e = image("e", "e");
			const f = image("f", "f");
			const g = image("g", "g");
			const h = new Element("a", {class: "editor-image", href: "/editor/1000/h.jpg", "data-zoom": ""}, [new Element("img", {src: "/editor/500/h.jpg"})]);

			const photo = (letter, attributes, children = []) => {
				const element = new Element("a", {id: "image-"+ letter, class: "gallery-photo", href: "/editor/1000/"+ letter +".jpg", target: "_blank", "data-zoom": "/editor/1000/"+ letter +".jpg", ...attributes}, [new Element("img", {src: "/editor/500/"+ letter +".jpg"}), ...children]);
				element.name = letter;
				return element;
			};

			const gestures = id => template([
				new Element("a", {href: "/gallery/photo:update?id="+ id, class: "btn"}, [new Text("Modifier")]),
				new Element("a", {"data-ajax": "/gallery/photo:doDelete", "post-id": String(id), "data-confirm": "", class: "btn"}, [new Text("Supprimer")])
			]);

			const q = photo("q", {"data-zoom-label": "Camille Roux · Photo prise en juin 2026", "data-zoom-caption": "Planche de laitues"}, [gestures(3)]);
			const r = photo("r", {}, [gestures(4)]);
			const s = photo("s", {});
			// Un template sous un autre nœud que le lien, comme dans le contenu que porte ce lien
			const t = photo("t", {}, [new Element("span", {}, [gestures(6)])]);

			d.name = "d";
			h.name = "h";

			const hidden = media(e);
			hidden.visible = false;

			const body = new Element("body");

			const main = new Element("main", {}, [
				new Element("figure", {"data-zoom-neighbours": ""}, [media(a), media(d), media(b), hidden, media(c)]),
				new Element("figure", {"data-zoom-neighbours": ""}, [media(f)]),
				new Element("p", {}, [g, h, t]),
				new Element("div", {class: "gallery-photos", "data-zoom-neighbours": ""}, [q, r, s].map(element => new Element("figure", {}, [element])))
			]);
			main.name = "main";

			const header = new Element("header");
			header.name = "header";

			const frozen = new Element("div");
			frozen.name = "frozen";
			frozen.inert = true;

			[main, header, frozen].forEach(node => body.append(node));

			document.body = body;

			const context = vm.createContext({document, window, Lime, qsa, Image});

			const EditorZoom = vm.runInContext('.json_encode($isUnderEditable).' + fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/zoom.js').', "utf8") +"\n;EditorZoom", context);

			const zoomPart = selector => body.qs(".editor-zoom").qs(selector);

			const click = (target, init = {}) => fire("click", target, init);
			const clickIn = selector => click(zoomPart(selector));
			const gesture = index => zoomPart(".editor-zoom-caption").lastElementChild.lastElementChild.children[index];
			// Ce que fait remove(vanish: TRUE) : le nœud annoncé, puis retiré
			const vanish = node => {
				fire("ajaxVanish", node);
				node.remove();
			};
			const key = (name, target = document.activeElement ?? body) => fire("keydown", target, {key: name});
			const escape = () => closers.some(closer => closer());
			const touchmove = count => fire("touchmove", zoomPart(".editor-zoom-image"), {touches: Array(count).fill({clientX: 0, clientY: 0})}).defaultPrevented;
			const swipe = (fromX, toX, fromY, toY) => {
				fire("touchstart", zoomPart(".editor-zoom-image"), {touches: [{clientX: fromX, clientY: fromY}]});
				fire("touchend", zoomPart(".editor-zoom-image"), {changedTouches: [{clientX: toX, clientY: toY}]});
			};
			const loadAll = () => loaders.forEach(loader => loader.load());

			const p = image("p", "p");

			const openPanel = (children = []) => {
				const panel = new Element("div", {class: "panel open"}, children.map(media));
				panel.name = "panel";
				panel.style.zIndex = String(Lime.getZIndex());
				body.append(panel);
				panels.push(panel);
				fire("panelAfterShow", panel);
				return panel;
			};

			const closePanel = panel => {
				panel.closing = true;
				fire("panelClose", panel);
				panel.remove();
			};

			const name = node => (node === null) ? null : (node.name ?? (node.closest(".editor-zoom-close") ? "close" : node.tag));

			const state = () => {

				const zoom = body.qs(".editor-zoom");
				const inert = body.children.filter(node => node.inert).map(node => node.name);

				if(zoom === null) {
					return {open: false, name: null, focus: name(document.activeElement), inert};
				}

				const copy = zoom.qs(".editor-zoom-copy");
				const shown = [a, b, c, e, f, g, h, p, q, r, s, t].find(node => copy.qs("img").getAttribute("src").endsWith("/"+ node.attributes.id?.substring(6) +".jpg")) ?? null;

				return {
					open: true,
					name: (shown === null) ? null : shown.name,
					zIndex: parseInt(zoom.style.zIndex),
					label: zoom.qs(".editor-zoom-label").textContent,
					captionHidden: zoom.qs(".editor-zoom-text").hidden,
					captionBlockHidden: zoom.qs(".editor-zoom-caption").hidden,
					rowHidden: zoom.qs(".editor-zoom-caption").lastElementChild.hidden,
					actions: (actions => actions.hidden ? null : actions.children.map(node => [node.tag, node.getAttribute("href") ?? node.getAttribute("data-ajax"), node.textContent]))(zoom.qs(".editor-zoom-caption").lastElementChild.lastElementChild),
					previous: zoom.qs(".editor-zoom-previous").hidden === false,
					next: zoom.qs(".editor-zoom-next").hidden === false,
					imageNext: zoom.qs(".editor-zoom-image").classList.contains("editor-zoom-image-next"),
					src: copy.qs("img").getAttribute("src"),
					natural: zoom.style.getPropertyValue("--editor-zoom-natural"),
					copy: copy.outerHTML,
					focus: name(document.activeElement),
					inert
				};

			};

			const observed = {steps: [], keys: []};

			'.$gestures.'

			process.stdout.write(JSON.stringify(observed));
		';

		// Sans résultat, l'échec est déjà dit : les assertions échouent ensuite sur des valeurs nulles au lieu de lever
		return $this->evalNode($script) ?? [];

	}

}
?>
