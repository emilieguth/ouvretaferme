// Les contrôles de la vue des scènes : ceux de three, dont le geste à deux doigts suit l'usage des cartes du téléphone.
//
// three applique à chaque mouvement d'un doigt le zoom, qui suit l'écart des deux doigts, et la rotation ou le déplacement,
// qui suit leur milieu : pincer tourne la vue, tordre les doigts l'incline. Ici, en rotation (`DOLLY_ROTATE`), le geste fait
// ce qu'il fait sur une carte : pincer zoome, tordre les doigts tourne le cap autant que leur angle (en azimut : sous une vue
// inclinée, la carte tourne un peu moins à l'écran), les deux à la fois s'ils se combinent, et glisser les deux doigts vers
// le haut ou le bas incline la vue, seule, jusqu'à ce qu'un doigt se lève. Un glissé de côté ne fait rien. En panoramique
// (`DOLLY_PAN`), les premiers pixels choisissent le zoom ou le déplacement.
//
// La bibliothèque ne se modifie pas : la sous-classe reprend les quatre méthodes par lesquelles three 0.170 traite deux doigts,
// et n'appelle ensuite que les siennes pour ce que le geste a retenu. Un doigt, la souris, la molette et le clavier restent
// ceux de three. Module ES sans import : `SceneLoader` lui passe la classe de three qu'il a chargée, three n'étant nommé que
// par lui.

export function sceneExtendControls(MapControls) {

	return class SceneControls extends MapControls {

		// En pixels CSS, le chemin que les doigts parcourent avant que le geste choisisse ce qu'il fait : sous ce seuil, la vue
		// ne bouge pas, pour qu'un doigt posé de travers ne décide pas à lui seul
		static THRESHOLD = 10;

		// Les doigts l'emportent sur leur milieu quand ils ont bougé l'un par rapport à l'autre au moins autant que leur milieu
		// s'est déplacé : pincer ou tordre avec un doigt immobile donne 2, glisser les deux doigts ensemble presque 0
		static RATIO = 1;

		// En radians, la torsion des doigts qui engage la rotation du cap. Un pincement tord toujours un peu les doigts : ces
		// degrés-là ne tournent pas la carte, et ne sont pas rattrapés ensuite, ce qui la ferait sauter d'autant
		static TWIST = 10 * Math.PI / 180;

		// En millisecondes, le temps pendant lequel un geste doit rester un pincement ou une torsion avant d'être pris pour tel :
		// celui qu'un doigt met à partir après l'autre. Le navigateur remet un mouvement par doigt, et tant que le second n'a
		// pas suivi le premier, deux doigts qui glissent ensemble ressemblent à un pincement autour d'un doigt immobile
		static CONFIRM = 50;

		// Le geste à deux doigts en cours : ce qu'il fait une fois choisi, depuis quand il ressemble à un pincement ou à une
		// torsion, le vecteur et le milieu des doigts au départ, l'angle des doigts au départ et au dernier mouvement, et si le
		// cap suit
		gesture = null;

		_handleTouchStartDollyRotate(event) {
			super._handleTouchStartDollyRotate(event);
			this.startGesture();
		}

		_handleTouchStartDollyPan(event) {
			super._handleTouchStartDollyPan(event);
			this.startGesture();
		}

		// Le zoom ou la rotation coupés, le geste reste celui de three
		_handleTouchMoveDollyRotate(event) {

			if(this.enableZoom === false || this.enableRotate === false) {
				super._handleTouchMoveDollyRotate(event);
				return;
			}

			const measure = this.measure();

			switch(this.decideRotate(measure, event.timeStamp)) {

				case 'map' :
					this._handleTouchMoveDolly(event);
					this.twist(measure);
					break;

				// Le départ de la rotation n'avance qu'au mouvement qui l'applique : le chemin parcouru sous le seuil est rattrapé
				// d'un coup. Le cap se recale à chaque mouvement, three recalculant les deux composantes à chaque appel
				case 'pitch' :
					this._rotateStart.x = measure.middle.x;
					this._handleTouchMoveRotate(event);
					break;

			}

		}

		_handleTouchMoveDollyPan(event) {

			if(this.enableZoom === false || this.enablePan === false) {
				super._handleTouchMoveDollyPan(event);
				return;
			}

			switch(this.decidePan(this.measure())) {

				case 'zoom' :
					this._handleTouchMoveDolly(event);
					break;

				case 'pan' :
					this._handleTouchMovePan(event);
					break;

			}

		}

		startGesture() {

			const { vector, middle, angle } = this.measure();

			this.gesture = { action: null, mapSince: null, vector, middle, angle, last: angle, twisting: false };

		}

		/**
		 * Ce que fait le geste en rotation, choisi une fois pour toutes dès que les doigts ont parcouru `THRESHOLD` : 'map' (zoom
		 * et cap, les doigts ont bougé l'un par rapport à l'autre pendant `CONFIRM`) ou 'pitch' (inclinaison, leur milieu est
		 * surtout monté ou descendu), ou null tant que rien n'est choisi. `time` est l'heure du mouvement, `event.timeStamp`.
		 */
		decideRotate(measure, time) {

			if(this.gesture.action !== null) {
				return this.gesture.action;
			}

			const { fingersMoved, middleMoved, dx, dy } = this.compare(measure);

			if(Math.max(fingersMoved, middleMoved) < SceneControls.THRESHOLD) {
				this.gesture.mapSince = null;
				return null;
			}

			if(fingersMoved >= SceneControls.RATIO * middleMoved) {

				this.gesture.mapSince ??= time;

				if(time - this.gesture.mapSince >= SceneControls.CONFIRM) {
					this.gesture.action = 'map';
				}

			} else if(Math.abs(dy) > Math.abs(dx)) {
				this.gesture.action = 'pitch';
			} else {

				// Un glissé de côté ne fait rien, et ne décide rien non plus : le geste repart d'ici, et ce qui suit, une torsion ou
				// un glissé vertical, choisit sur son propre chemin sans emporter celui-ci. Le zoom et l'inclinaison rattrapent
				// depuis leur départ, qui repart donc d'ici lui aussi
				this.startGesture();
				this._dollyStart.set(0, measure.spread);
				this._rotateStart.set(measure.middle.x, measure.middle.y);

			}

			return this.gesture.action;

		}

		/**
		 * Ce que fait le geste en panoramique, choisi une fois pour toutes dès que les doigts ont parcouru `THRESHOLD` : 'zoom'
		 * quand l'écart des doigts a varié au moins autant que leur milieu s'est déplacé, 'pan' sinon, ou null avant le seuil.
		 */
		decidePan(measure) {

			if(this.gesture.action !== null) {
				return this.gesture.action;
			}

			const { spreadMoved, middleMoved } = this.compare(measure);

			if(Math.max(spreadMoved, middleMoved) < SceneControls.THRESHOLD) {
				return null;
			}

			this.gesture.action = (spreadMoved >= SceneControls.RATIO * middleMoved) ? 'zoom' : 'pan';

			return this.gesture.action;

		}

		// Le cap suit l'angle des doigts une fois la torsion engagée : un tour des doigts dans le sens des aiguilles d'une montre
		// tourne la carte dans le même sens à l'écran, ce que three appelle tourner à droite
		twist(measure) {

			if(this.gesture.twisting === false) {

				const twisted = this.wrap(measure.angle - this.gesture.angle);

				if(Math.abs(twisted) < SceneControls.TWIST) {
					return;
				}

				// Le cap part du seuil, pas de l'angle atteint : un geste rapide, qui le franchit d'un grand pas, tourne autant
				// qu'un geste lent
				this.gesture.twisting = true;
				this.gesture.last = this.gesture.angle + Math.sign(twisted) * SceneControls.TWIST;

			}

			this._rotateLeft(- this.wrap(measure.angle - this.gesture.last));
			this.gesture.last = measure.angle;

		}

		// Le chemin des doigts depuis le départ du geste : l'un par rapport à l'autre (pincement et torsion), en écart seul, et
		// celui de leur milieu
		compare(measure) {

			const dx = measure.middle.x - this.gesture.middle.x;
			const dy = measure.middle.y - this.gesture.middle.y;

			return {
				fingersMoved: Math.hypot(measure.vector.x - this.gesture.vector.x, measure.vector.y - this.gesture.vector.y),
				spreadMoved: Math.abs(measure.spread - Math.hypot(this.gesture.vector.x, this.gesture.vector.y)),
				middleMoved: Math.hypot(dx, dy),
				dx,
				dy
			};

		}

		// Une différence d'angle ramenée entre -π et π, pour qu'une torsion qui passe d'un côté à l'autre de l'horizontale ne
		// fasse pas un tour complet
		wrap(angle) {
			return Math.atan2(Math.sin(angle), Math.cos(angle));
		}

		// Les deux doigts lus comme three les lit, en coordonnées de page, à leur dernière place. Le vecteur va toujours du premier
		// doigt posé au second : pris depuis le doigt qui vient de bouger, il se retournerait d'un demi-tour selon celui qui bouge
		measure() {

			const first = this._pointerPositions[this._pointers[0]];
			const second = this._pointerPositions[this._pointers[1]];

			const vector = { x: second.x - first.x, y: second.y - first.y };

			return {
				vector,
				spread: Math.hypot(vector.x, vector.y),
				middle: { x: (first.x + second.x) / 2, y: (first.y + second.y) / 2 },
				angle: Math.atan2(vector.y, vector.x)
			};

		}

	};

}
