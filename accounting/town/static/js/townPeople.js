/**
 * Les gens du bourg : vingt et un rôles tenus par les six personnages de la paire commune et deux de la paire du bourg,
 * chacun à son poste, et avec un plan l'équipe de la saison, neuf au plus, à la place des quatre équipiers. Celui qui
 * reçoit le camion fait quelques pas à l'ouest du cochon tant que le camion est sur la place. Le vendeur, derrière
 * l'étal des clients, le garnit de ce que la camionnette livre, et les mois de ventes, de deux à quatre acheteurs
 * viennent tour à tour y prendre une cagette, paient et la rapportent chez eux (`trade()`). Avec un plan, celui qui
 * charge lance à la camionnette les caisses de la récolte, que les quatre pousseurs rapportent du champ dans leurs
 * brouettes, et l'équipe fait la fête au lieu des salaires, attablée, à la grille, qui danse ou debout, chacun sur son
 * avatar quand le lecteur a le droit de le voir ; sans plan, les quatre équipiers cueillent au champ dessiné. La
 * présidente fait les cent pas devant l'État et passe sur son banc ce qui reste de six mois, le marchand salue chaque
 * mois devant la concession. Au poste, chacun attend comme dans la maquette, la tête qui se tourne ; le gardien salue
 * le camion qui rentre au dépôt, et le magasinier prend la palette au bout du hayon du camion arrêté sur la place, à
 * demi accroupi, comme qui pose ou prend une caisse. Celui qui reçoit salue le camion à son arrivée sur la place et à
 * son départ, et saute de joie au bout de ses pas ; le magasinier saute le mois d'une paie, les associés saluent puis
 * sautent le mois d'un apport. D'une pose à l'autre, le corps passe en un quart de seconde. Le lanceur sourit en
 * lançant, et qui reçoit la foudre est surpris (`feel()`).
 *
 * Tout est une fonction du temps, comme les véhicules (`TownMotion`) : la barre des mois et la pause rendent un instant
 * sans rien rejouer. Les calculs, statiques, ne touchent ni three ni le document, pour se jouer seuls.
 *
 * Sans étiquette. Le vendeur répond au clic en jonglant avec trois balles, et la fiche des clients s'ouvre comme sur leur
 * étal ; la présidente ouvre sa fiche et salue (`wave()`). Ces gestes suivent l'horloge de la page, comme ceux du décor
 * (`TownDecor`).
 */
class TownPeople {

	// La taille d'une personne, celle de la maquette (POC acteurs.js:30), sur un corps de la même hauteur
	static SCALE = 1.55;

	// Le plus de personnes de cette troupe, celle qui tient les postes et marche : chacune pèse jusqu'à 2 000 triangles,
	// autant qu'un tiers du plateau. Les passagers de la montgolfière et la tête à la fenêtre des associés
	// n'en sont pas, ni l'équipe attablée aux salaires, qui suit la structure (`PARTY`), et `ScenePeak` les compte avec le
	// reste de la scène. Il borne les rôles du `CAST`, et non les seuls montés ensemble, pour que le budget de la troupe se
	// décide à l'ajout d'un rôle et non à sa rencontre
	static CEILING = 22;

	// L'allure de qui suit un véhicule, 1,4 m/s à taille réelle, en mètres du plateau par seconde
	static SPEED = 1.4 * TownPeople.SCALE;

	// De combien la phase du pas avance par mètre parcouru : un cycle de jambes par foulée de la maquette (PER-39, POC
	// acteurs.js:27), 3,1 m du plateau
	static STRIDE = 2 * Math.PI / 3.1;

	// Le temps que prend un changement de cap à l'arrêt, en secondes : une personne se tourne, elle ne saute pas d'un cap
	// à l'autre
	static TURN = .35;

	// Qui emporte une cagette à bout de bras se tourne en `LADEN_TURN` secondes et marche à `LADEN_SPEED` : en `TURN`, la
	// cagette, à une demi-envergure de son axe, balaie un demi-tour à plus de 10 m/s, un coup de fouet, et à `SPEED`, le pas
	// la porte au-delà de 3 m/s. Les deux valent de la remise jusqu'à ce que la cagette soit rangée chez lui (`laden`)
	static LADEN_TURN = 1.2;
	static LADEN_SPEED = .75 * TownPeople.SPEED;

	// Qui repart dans une autre direction que son cap ne pivote pas sur place : au-delà de `BEND_GATE` radians d'écart, il
	// tourne en marchant sur un arc de `ARC` mètres de rayon au plus, puis rejoint son trajet sur `REJOIN` mètres au plus et
	// jamais plus de la moitié de ce qu'il en reste. L'arc et le rejoint allongent son chemin : il le fait plus vite que
	// l'allure du trajet, jamais plus de `HASTE` fois, et ce que ce plafond ne fait pas tenir dans la traite se garde en
	// retard, qui décale ses traites suivantes jusqu'à ce qu'une attente l'absorbe. L'arc se resserre tant que le rejoint
	// tournerait plus serré que lui. Sous `ARC_LEAST` mètres de rayon, l'arc serait un pivot qui tourne trop vite : la
	// personne se tourne alors à l'arrêt, en `TURN` secondes, en `LADEN_TURN` quand elle emporte sa cagette
	static ARC = .7;
	static HASTE = 1.2;
	static ARC_LEAST = .2;
	static REJOIN = 9;

	// L'écart entre deux points d'un rejoint, en mètres, où se mesure sa longueur, et le moins de points qu'il en compte
	static SAMPLE = .02;
	static SAMPLES = 24;
	static BEND_GATE = .3;

	// Le rayon, en mètres du plateau, où une personne tourne en passant par un point de `via`
	static BEND = 1;

	// Le véhicule dont celui qui reçoit suit les arrêts sur la place
	static TRUCK = 'truck';

	// Six silhouettes pour dix-huit rôles, tous ensemble avec un plan : ceux qui travaillent côte à côte, pousseurs ou
	// équipiers, en ont chacun une, et deux silhouettes identiques ne se rapprochent pas à moins de 40 m, où l'œil ne les
	// rapproche plus, ni à la fête ni au champ dessiné. Les équipiers prenant quatre silhouettes, celui qui reçoit et le
	// magasinier, à l'ouest du cochon, prennent les deux autres. Au marché, le vendeur et trois acheteurs en prennent
	// quatre différentes, et les associés, trop près du comptoir, gardent les deux qui restent. La paire du bourg
	// (`TOWNSFOLK`) habille la présidente, le marchand et le quatrième acheteur, qui prend la silhouette du marchand, à
	// plus de 40 m de lui, puis le premier acheteur et le second vendeur, qui ont chacun la leur : aucune silhouette de la
	// paire commune ne reste à 40 m de tout le marché, et le second vendeur garnit l'étal à côté du premier acheteur
	// (`Scene.t.php`)
	static CAST = {
		receiver: 'paysan-b',
		keeper: 'paysan-d',
		guard: 'paysan-c',
		seller: 'paysan-d',
		customerFirst: 'paysan-h',
		customerSecond: 'paysan-f',
		customerThird: 'paysan-b',
		customerFourth: 'paysan-g',
		associateWest: 'paysan-c',
		associateEast: 'paysan-a',
		loader: 'paysan-e',
		sellerSecond: 'paysan-i',
		barrowFirst: 'paysan-b',
		barrowSecond: 'paysan-d',
		barrowThird: 'paysan-c',
		barrowFourth: 'paysan-f',
		pickerFirst: 'paysan-a',
		pickerSecond: 'paysan-c',
		pickerThird: 'paysan-e',
		pickerFourth: 'paysan-f',
		president: 'president',
		dealer: 'paysan-g'
	};

	// Les rôles dont la silhouette est dans la paire du bourg, que seul le bourg montre, et non dans la paire commune
	static TOWNSFOLK = ['president', 'dealer', 'customerFirst', 'customerFourth', 'sellerSecond'];

	// Le poste de chacun, où un mois arrêté le montre : `at` son pied et `facing` le point qu'il regarde, en mètres du
	// plateau. Un poste tenu à un lieu se donne dans le repère de son modèle, depuis une de ses ancres (`shift` puis `gaze`,
	// en mètres du modèle) : il suit le lieu si sa place ou sa taille changent. `vehicle` nomme le véhicule sans lequel le
	// rôle n'a pas lieu d'être, et `rolling` dit qu'il ne l'a pas non plus quand ce véhicule n'a aucune traite
	static POSTS = {
		// Celui qui reçoit et le magasinier se tiennent à l'ouest du cochon, tournés vers l'arrêt du camion sur la place,
		// comme dans la maquette (POC annee.js:143-145, :195), le seul côté où ne passe ni pièce ni véhicule. Les points de la
		// maquette ne se reprennent pas : rapportés au cochon, ils sont sur la sortie ouest du camion, rapportés à son arrêt,
		// sur son demi-tour. Ils tiennent le couloir qui reste entre le cochon plein et la voie du camion
		receiver: { at: [-10, 1], facing: TownVehicles.ROUTES.truck.far },
		keeper: { at: [-11, 2], facing: TownVehicles.ROUTES.truck.far },
		// Seul au dépôt comme dans la maquette (POC annee.js:481), dans le renfoncement ouest de sa baie, derrière la façade,
		// à côté de la pile, tourné vers le rideau : le camion qui s'y gare le cul contre le rideau
		// (`TownVehicles.ROUTES.truck`) recule à côté de lui, et la boite qu'il pousse devant lui, prolongée au-delà de son
		// arrêt, ne l'atteint pas (PER-04)
		guard: { place: 'suppliers', anchor: 'garde', shift: [0, 0], gaze: [2.24, 2.27] },
		// Derrière l'étal, dans son allée, ventre au bord du plateau et face aux clients, comme dans la maquette (POC
		// annee.js:407), du côté ouest de son ancre, le plus près de la dépose où il garnit l'étal (`MARKET`), entre les deux
		// places du comptoir
		seller: { place: 'customers', anchor: 'vendeur', shift: [-3.6, .1], gaze: [-3.6, 5] },
		// Le second vendeur, au nord-ouest de la dépose, tourné vers elle : hors de l'allée du premier, loin des places du
		// comptoir, et hors de la route de la camionnette qui contourne l'étal par le nord
		sellerSecond: { place: 'customers', anchor: 'depose', shift: [-1.1, -1.8], gaze: [0, 0] },
		// Les quatre acheteurs attendent leur tour en arc au sud de l'étal, deux à deux, chacun tourné vers la place du
		// comptoir où il va (`MARKET.spots`), à quelques pas d'elle : un mois de garnissage, deux venues tiennent encore
		// entre le retour du vendeur et l'arrêt du mois (`trade()`). La pile des clients est derrière eux
		customerFirst: { place: 'customers', anchor: 'client2', shift: [-5.64, .7], gaze: [-4.1, -1.85] },
		customerSecond: { place: 'customers', anchor: 'client2', shift: [-1.64, .83], gaze: [-3.1, -1.85] },
		customerThird: { place: 'customers', anchor: 'client2', shift: [-3.77, 1.5], gaze: [-4.1, -1.85] },
		customerFourth: { place: 'customers', anchor: 'client2', shift: [.09, .17], gaze: [-3.1, -1.85] },
		// De part et d'autre du seuil des associés
		associateWest: { at: [57.3, -17], facing: [50, -8] },
		associateEast: { at: [60.3, -16.6], facing: [53, -6] },
		// Dans le hangar, derrière sa brouette, tourné vers la porte, le long du mur est : hors de ce que la remorque fait
		// glisser par la porte (`TownVehicles.SITES`) et au sud du tas de la récolte (`TownHarvest.PILE`)
		loader: { at: [-78.05, -17.9], facing: [-78.05, -10], vehicle: TownVehicles.VAN, rolling: true },
		// Les quatre pousseurs, côte à côte au nord de la cour des brouettes (`TownField.YARD`), le nez au sud, vers la route
		// du champ, leur brouette devant eux. À 3,75 m l'un de l'autre, et non aux 1,5 m de la maquette (retour du 2026-11-01) :
		// un demi-tour à son poste fait balayer à sa brouette un cercle de 3,2 m autour de lui. Le plus à l'est reste à l'ouest
		// du mur du hangar, en x = -92
		barrowFirst: { at: [-103.75, -3.5], facing: [-103.75, 0] },
		barrowSecond: { at: [-100, -3.5], facing: [-100, 0] },
		barrowThird: { at: [-96.25, -3.5], facing: [-96.25, 0] },
		barrowFourth: { at: [-92.5, -3.5], facing: [-92.5, 0] },
		// Les quatre équipiers du champ dessiné, sans plan, à leurs places de la maquette : dans les passe-pieds, au centre du
		// modèle (`TownField.PLACE`, -36,5 ; 19) décalé de `[4, -6]`, `[-3, 0]`, `[6, 6]` et `[-6, 3]`, tournés vers le nord ou
		// le sud, l'un sur deux
		pickerFirst: { at: [-32.5, 13], facing: [-32.5, 12] },
		pickerSecond: { at: [-39.5, 19], facing: [-39.5, 20] },
		pickerThird: { at: [-30.5, 25], facing: [-30.5, 24] },
		pickerFourth: { at: [-42.5, 22], facing: [-42.5, 23] },
		// La présidente, au départ de sa promenade, 5,5 m à l'est de celle de la maquette (`monde.js:258`), qui la pose sur le
		// parvis où passe la route des pièces de l'État : le parvis repoussé de 6,5 m vers la place, puis 4 m au nord, tournée
		// au cap 1,6 où elle finit un aller et retour
		president: { place: 'state', anchor: 'parvis', shift: [-2.857, 4.629], gaze: [-2.836, 5.343] },
		// Le marchand, à côté de la porte de la concession, 4,2 m à l'ouest d'elle, au cap 0,3. La maquette le met 3,6 m à l'ouest
		// et 1,4 m plus au nord (`annee.js:482`), où ses pieds entrent de 7 cm dans le seuil, et la caisse qui saute lui
		// toucherait la tête à l'est d'ici
		dealer: { place: 'investments', anchor: 'sortie', shift: [-3, .4], gaze: [-2.789, 1.082] }
	};

	// Ce que fait un rôle hors de son poste : il marche jusqu'à `to`, par les points de `via` s'il en a, y regarde `gaze`
	// s'il s'y arrête, et revient. Ces points sont en mètres du plateau, ou dans le repère du lieu `place`, qu'ils suivent.
	// `follows` nomme le véhicule dont les sorties règlent les siennes. `carries` dit qu'il porte une caisse à l'aller
	// (`out`). `phase` décale le pas de deux marcheurs voisins, et `stray` borne en mètres l'écart de ses arcs au trajet,
	// là où un sentier étroit ne tient pas un arc de `ARC`. `hauls` dit qu'il va chercher la récolte aux planches
	// (`loop()`), par sa file `lane` de la route du champ (`TownField.BARROW_LANES`), `picks` qu'il cueille au champ
	// dessiné, au tour de `PICK` que décale ce nombre de secondes (`pick()`), et `presides` qu'il fait la promenade de la
	// présidente (`preside()`). Le vendeur et les acheteurs ont leur marché à eux (`trade()`)
	static GESTURES = {
		// Quelques pas vers le sud une fois le camion salué, comme dans la maquette (POC annee.js:150-157), tourné vers le
		// cochon au bout
		receiver: { to: [-9.5, 4.5], gaze: [0, 0], follows: TownPeople.TRUCK, phase: 0 },
		// Chacun droit au sud, par la cour qui touche la route du champ, puis à l'ouest sur sa file : le plus à l'ouest prend la
		// file la plus au nord, si bien qu'aucun trajet ne coupe celui d'un autre (`getHaul()`). Ils repartent de la planche sur place
		// (`stray`) : `loop()` réserve leur passage sur le trajet, et l'arc d'un retour, avec les 3,13 m de brouette au bout, en sortirait
		barrowFirst: { lane: 0, hauls: true, phase: 1.6, stray: 0 },
		barrowSecond: { lane: 1, hauls: true, phase: 3.7, stray: 0 },
		barrowThird: { lane: 2, hauls: true, phase: .4, stray: 0 },
		barrowFourth: { lane: 3, hauls: true, phase: 2.5, stray: 0 },
		// Par leur passe-pied vers l'est, puis en biais au sud-est, jusqu'au coin sud-est des planches. La maquette les menait
		// au sud de la boucle où le camion tourne sur la place, mais le nez du camion qui y entre balaie cette dépose : la
		// boite droit devant lui y passait à 1,13 m sous un cueilleur, et elle reste à 2,38 m de ce coin. Aucun ne passe à
		// moins de 5 m de l'axe d'un véhicule. Ils arrivent au bout du biais à 64 cm l'un de l'autre, dans l'ordre de leurs
		// postes du nord au sud, du nord-est au sud-ouest, pour qu'aucun trajet n'en coupe un autre, et 3 m plus loin, où
		// chacun pose sa caisse à autant de son voisin. Ils font leurs demi-tours sur place (`stray`) : l'arc de `ARC` d'un demi-tour
		// s'écarte de deux fois son rayon, et porterait chacun sur la caisse de son voisin. Le plus au nord, le plus loin de
		// sa dépose, fait son tour en moins d'un mois, pour cueillir chaque mois de récolte. Les décalages sont ceux de la
		// maquette
		pickerFirst: { via: [[-31.5, 13], [-29, 23]], to: [-27.5, 25.6], gaze: [-27, 26.47], picks: 5.4, carries: 'out', phase: .7, stray: .2 },
		pickerSecond: { via: [[-32, 19], [-29.45, 23.45]], to: [-27.95, 26.05], gaze: [-27.45, 26.92], picks: 3.2, carries: 'out', phase: 2.9, stray: .2 },
		pickerThird: { via: [[-30, 25], [-30.35, 24.35]], to: [-28.85, 26.95], gaze: [-28.35, 27.82], picks: 6.4, carries: 'out', phase: 1.3, stray: .2 },
		pickerFourth: { via: [[-31, 22], [-29.9, 23.9]], to: [-28.4, 26.5], gaze: [-27.9, 27.37], picks: 3.3, carries: 'out', phase: 3.5, stray: .2 },
		// La promenade de la présidente, que `preside()` parcourt : du nord au sud derrière son banc, puis au sud-est vers la
		// place. Celle de la maquette (`monde.js:258`) longe la façade sur le parvis, que la route des pièces de l'État
		// emprunte jusqu'à la porte puis jusqu'à la place : elle s'en écarte ici de 2,5 m au moins, assez pour qu'aucune
		// pièce grossie ne la touche. Elle tourne sur place, comme dans la maquette
		president: { place: 'state', via: [[3.571, 13.929]], to: [5.714, 15.357], presides: true, phase: 0, stray: 0 }
	};

	// Les rôles qui se tournent, sans quitter leur poste, vers un véhicule qui rentre à sa place de repos, et le regardent
	// `WATCH` secondes : le gardien vers le camion, qu'il salue à son arrivée
	static WATCHES = {
		guard: TownPeople.TRUCK
	};
	static WATCH = 2;

	// Les rôles qui saluent de la main le véhicule qu'ils regardent, à son arrivée
	static SALUTES = ['guard'];

	// Le rôle qui porte la palette du hayon du camion arrêté sur la place à la remorque du tracteur arrêté au quai, comme le
	// magasinier de la maquette (POC annee.js:343-400, `carry()`)
	static TENDER = 'keeper';

	// Son chemin de son poste à la place, et retour : à l'est de la voie du camion, qu'il ne coupe pas quand celui-ci arrive,
	// et à l'ouest du cochon plein
	static TENDER_WAY = [[-7.5, 7], [-7.5, 17]];

	// La palette dans ses mains, comme dans la maquette (POC annee.js:373) : `[devant lui, au-dessus du sol]`, en mètres
	// du plateau. Il la soulève du hayon en `PALLET_LIFT` secondes et la pose sur la remorque en `PALLET_SET`, ceux de la
	// maquette (`HP`, annee.js:293), et se tient pour la poser à `PALLET_FLANK` mètres de l'axe de la remorque, 1,15 m
	// au-delà de ses roues, que leur boite écarte de 1,7 m de cet axe : aux 90 cm de la maquette (annee.js:349), la caisse d'une palette pleine, à bout de bras, entrait dans la remorque
	static PALLET_HANDS = [1.25, 1.55];
	static PALLET_LIFT = .3;
	static PALLET_SET = .3;
	static PALLET_FLANK = 2.85;

	// Où il s'écarte une fois la palette posée, au sud-ouest de la remorque, avant qu'elle reparte : entre elle, qui
	// tourne au nord, et le camion, qui recule puis repart de la place, à 1 m au plus près de l'un et de l'autre en
	// marche, et hors de la boite que le camion pousse devant lui en reculant (PER-04). Droit devant lui, il resterait
	// sous la remorque qui démarre, et au droit du hayon sous le camion
	static PALLET_AWAY = [-7.5, 16];

	// Le rôle qui charge au dépôt, dans le camion garé le cul contre le rideau, la palette qu'il livrera le mois suivant
	// (`stock()`) : il la prend sur la pile de la baie, à son poste, et la pose sur le hayon abattu dans la baie, debout à
	// `PALLET_STAND` de son poste, en mètres du modèle du dépôt, toujours à l'ouest du hayon, hors de l'axe du camion. Elle
	// sort de la pile à `PALLET_PILE`, de l'ancre `pile` vers le fond puis en hauteur, en mètres du modèle : la palette du
	// haut
	static STOCKER = 'guard';
	static PALLET_STAND = [.5, .7];
	static PALLET_PILE = [-.43, .55];

	// Le rôle qui charge la récolte du tas du hangar dans la camionnette arrêtée à sa porte (`TownHarvest`, `getLoading()`)
	static LOADER = 'loader';

	// Un chargement n'a jamais plus de `HAND_MOST` caisses, qu'il porte à la main, par piles de `HAND_PILE` au plus : c'est
	// ce que la main charge pendant que la camionnette est à quai, ses portes refermées `DOCK_MARGIN` secondes au moins
	// avant son départ, et le reste attend au tas (`TownHarvest.getTake()`), décidé le 2026-11-05
	static HAND_PILE = 4;
	static HAND_MOST = 8;
	static DOCK_MARGIN = 1;

	// Au marché, le bord de la camionnette garée (`ROUTES.van.idle`) où le second vendeur prend chaque pile, en mètres de son
	// centre, à .95 m de ses portes, comme `DOCK.drop` au hangar
	static UNLOAD_DROP = 4.19;
	// Il y vient et en repart dans l'axe des portes, par un point à `UNLOAD_AXIS` mètres derrière ce bord : de biais, du poste
	// ou vers l'étal, il couperait le coin arrière de la camionnette
	static UNLOAD_AXIS = 1;

	// Où il charge, `[x, z]` du bourg. Il prend une pile en `take`, à l'ouest du tas et tourné vers lui, et la pose en
	// `drop`, dans la porte, tourné vers les portes arrière. Il y va de son poste par `around`, à l'ouest de sa brouette
	// laissée au poste, et en revient par le même chemin
	static DOCK = { take: [-79.5, -13.5], drop: [-79.31, -11.35], around: [[-79.1, -18.1]] };

	// À la main, celui qui charge arrive au tas `BEHIND` secondes après l'arrêt de la camionnette : son chemin longe l'axe
	// de sa marche arrière, et plus tôt il serait dans sa distance d'arrêt, qui court 3 m derrière ses portes arrière
	static BEHIND = .7;

	// Le second vendeur, qui décharge la camionnette au marché (`getUnloading()`) et regarnit l'étal de sa réserve
	// (`MARKET.reserve`) : à chaque cagette qu'un acheteur emporte, il en prend une à la réserve et la pose sur l'étal, une
	// fois l'acheteur reparti du comptoir (`unload()`). Un mois sans vente, il reste à son poste
	static SELLER_SECOND = 'sellerSecond';

	// Sa réserve, une pile de caisses de `RESERVE` (de front, de haut), posée à `RESERVE_REACH` m au-delà du point où il se
	// tient pour y prendre, face à lui : assez loin pour que la caisse qu'il tient contre son torse (`figure.hold()`), plus
	// avancée que tout son corps sous le haut de la pile, n'y entre pas (`Scene.t.php`). Elle ne baisse pas quand il en
	// prend une : l'étal n'en monte pas non plus, son compte est celui de la récolte (`TownHarvest`), et la scène ne montre
	// pas un stock que la donnée ne porte pas
	static RESERVE = [2, 3];
	static RESERVE_REACH = 1.45;

	// Les quatre qui poussent chacun sa brouette, comme dans la maquette (PER-47, FLX-64), et le temps qu'ils passent à la
	// charger au bord du champ, en secondes
	static PUSHERS = ['barrowFirst', 'barrowSecond', 'barrowThird', 'barrowFourth'];
	static LOAD = 1;

	// Ce qu'un pousseur souffle à son poste avant de repartir, en secondes, et le pas auquel leurs départs se règlent
	// (`loop()`). La brouette va à `BARROW_AHEAD` mètres devant lui et fait `BARROW_CLEAR` mètres de large avec sa marge, ses
	// sommets réels : deux brouettes l'une derrière l'autre dans une allée de planches n'ont pas la place de se croiser
	static REST = 25;
	static SWEEP_STEP = .25;
	static BARROW_AHEAD = 3.13;
	static BARROW_CLEAR = 1.4;

	// De combien le bout d'une brouette saute d'un pas de `SWEEP_STEP` à l'autre avant de se tenir pour fouetté (`loop()`). Valeur réglée :
	// plus haut, les virages de la rangée se croisent sans se voir ; à 0,8, une allée à planches profondes laisse un pousseur plus de 80 s à son poste
	static WHIP = 1.25;

	// Son allure la plus vive sur une traite, sa croisière (`TownMotion.ease()`, 4/3 de son pas moyen), un peu au-dessus
	static SWEEP_MOST = 1.34;

	// Ce qu'une brouette en marche laisse à celle d'un pousseur rentré, qui ne bouge pas : moins qu'entre deux qui se croisent
	static PARKED_CLEAR = 1.1;

	// Ce qu'une brouette garde de l'axe de la camionnette (`getVanLines()`) : la moitié de sa caisse, 1,25 m, et la moitié de `BARROW_CLEAR`.
	// Le bout de sa caisse, de son milieu, à sa taille (`TownVehicles.SCALES`)
	static VAN_CLEAR = 2;
	static VAN_REACH = 3.24;

	// Au-delà, quel que soit leur cap, rien ne se touche : deux qui bougent, le cercle d'un virage compris (`.1` de sa marge), et une brouette et un poste
	static SWEEP_FAR = 2 * TownPeople.BARROW_AHEAD + TownPeople.BARROW_CLEAR + .1;
	static PARKED_REACH = TownPeople.BARROW_AHEAD + TownPeople.PARKED_CLEAR;

	// Jusqu'où, au nord des postes, une allée qui coupe leur rangée se rejoint par le passage entre deux d'entre eux (`getGate()`),
	// et de combien ce passage peut s'écarter de son axe : la moitié de la plus étroite (`TownField.ALLEYS`), pour rester sur sa terre
	static GATE_NORTH = -6;
	static GATE_REACH = 1.1;

	// La sortie la plus courte d'un demi-tour, en secondes d'aller : en deçà, elle se lit comme une hésitation et il reste au poste
	static CUT_LEAST = 15;

	// Ce qu'il lui faut avant le dernier soir, en secondes, pour s'être retourné à son poste (`TURN`) : le 31 décembre reste à l'écran
	static SETTLE = 2 * TownPeople.TURN;

	// Les poses d'un pousseur, qu'un avatar prend une fois avant de prendre sa brouette (`assemblePusher()`)
	static PUSHER_POSES = ['stand', 'walk'];

	// Le tour d'un équipier du champ dessiné, en secondes, celui de la maquette (PER-41) : accroupi à cueillir, la pose de
	// sa caisse, l'attente. L'aller et le retour se font au pas de tous (`SPEED`) et non en 3,4 s et 3,3 s comme dans la
	// maquette, dont les trajets sont deux à trois fois plus courts : avec ces secondes, il courrait sur ceux du bourg. Il
	// recommence aussitôt, tout au long de l'exercice, sans se caler sur le mois, qu'un tour au pas peut dépasser
	static PICK = [2.4, .5, .4];

	// L'attente de chacun, celle de la maquette (pose « attend », PER-06 et PER-33), se joue sur l'horloge de la page
	// (`updateIdle()`, `figure.idle()`) : le bourg en pause, sur un mois choisi ou au bout de la lecture, garde des gens qui
	// respirent. Elle vit pleine dans les poses de `IDLE_POSES`, debout, attablé ou sur un banc ; dans les autres, que la
	// maquette anime déjà sur le temps de la scène, il ne reste que le souffle, et rien en marchant. Seul qui se tient debout
	// monte et descend
	static IDLE_POSES = ['stand', 'table', 'bench'];

	// Les gestes de l'attente (`figure.gestures`) reviennent pour chacun toutes les `GESTURE_GAP` secondes, `[au moins, au
	// plus]`, tirées de son rôle. Le tirage tient sur `GESTURE_CYCLE` secondes, qui se répètent : assez long pour que la
	// redite ne se voie pas, et borné pour que deux voisins, à moins de `NEIGHBOUR` mètres du plateau l'un de l'autre à leur
	// poste, ne fassent jamais le même geste ensemble. La main parle ou va à la nuque, qui a un voisin le regarde, et à la
	// fête, le verre se lève aussi : la table rapproche neuf convives, et trois gestes n'y suffiraient pas
	static GESTURE_GAP = [6, 12];
	static GESTURE_CYCLE = 240;
	static NEIGHBOUR = 6;
	static GESTURES_TOWN = ['talk', 'nape', 'glance'];
	static GESTURES_PARTY = ['toast', 'talk', 'glance', 'nape'];
	static NO_GESTURE = { name: null, age: 0 };

	// La durée du salut et de qui pose ou prend une caisse, en secondes, comme dans la maquette, où le client prend la
	// sienne à l'étal un peu plus lentement : c'est le pas de celui qui charge au tas (`FETCH`)
	static SALUTE = 1.1;
	static STOW = .5;
	static FETCH = .6;

	// Le vendeur, qui tient l'étal des clients, et les quatre acheteurs qui viennent y prendre une cagette, dans l'ordre où
	// ils viennent le mois de ventes : ceux de rang pair à la place ouest du comptoir, les autres à la place est
	static SELLER = 'seller';
	static CUSTOMERS = ['customerFirst', 'customerSecond', 'customerThird', 'customerFourth'];

	// Le marché, dans le repère du lieu des clients, en mètres de son modèle, chaque point depuis une ancre du modèle :
	// `spots`, les deux places du comptoir, ventre au bord du plateau, de part et d'autre du vendeur à un demi-mètre, d'où
	// l'acheteur le regarde par-dessus l'étal et prend la cagette de ses mains ; `stall` et `bend`, par où passe l'allée du
	// vendeur (`TownPlaces.ALLEY`), au nord des caisses de la dépose, puis au bout ouest de l'étal, entre le plateau et les
	// poteaux de l'auvent ; `stack`, où le second vendeur pose sur l'étal les caisses qu'il décharge (`getUnloading()`) et
	// celles qu'il apporte (`unload()`), et `reserve`, où il prend ces dernières, au nord de son poste, du côté opposé aux
	// acheteurs
	static MARKET = {
		spots: [['client2', [-4.1, -1.85]], ['client2', [-3.1, -1.85]]],
		stall: ['depose', [0, -.9]],
		stack: ['depose', [-1.75, 0]],
		bend: ['vendeur', [-5.25, 0]],
		reserve: ['depose', [-1, -2.6]]
	};

	// Les acheteurs d'un mois de ventes, `[au moins, au plus]`, le plus fort mois de l'exercice en faisant venir le plus et un
	// mois sans vente aucun. Ils arrivent au comptoir l'un après l'autre, également espacés, à `SLOT` secondes au moins l'un
	// de l'autre : le vendeur a servi le précédent, et deux acheteurs qui se suivent à la même place ne s'y croisent pas.
	// Chacun part de chez lui et y est rentré dans la part `SHOPPING` du mois, pour que l'arrêt d'un mois trouve chacun à
	// son poste
	static SHOPPERS = [2, 4];
	static SHOPPING = [.02, .98];
	static SLOT = 2;

	// Au comptoir, en secondes : le choix, la cagette que le vendeur prend sous l'étal (`STOW`) puis tend, que l'acheteur
	// reçoit à mi-geste (`TEND`), et le paiement, tourné vers la pile des clients, la pièce partant de ses mains à mi-geste
	// (`PAY`). Entre les deux, il recule de `BACK_STEP` mètres face à l'étal, ce qui libère sa place, puis se tourne vers
	// la pile, cagette en mains (`LADEN_TURN`). Le buste de qui paie se penche de `PAY_BOW` radians
	static CHOICE = 1;
	static TEND = .6;
	static PAY = .6;
	static BACK_STEP = .8;
	static PAY_BOW = .3;

	// Le choix, au plus fort : le bras droit montre les cagettes, levé devant à `POINT[0]` radians, le buste penché de
	// `POINT[1]` radians au-dessus de l'étal, la tête relevée d'autant vers le vendeur, qu'il regarde en montrant
	static POINT = [-.9, .2];

	// Les mains de qui paie, d'où part la pièce, `[devant lui, au-dessus du sol]`, en mètres du plateau
	static PAY_HANDS = [.35 * TownPeople.SCALE, 1.05 * TownPeople.SCALE];

	// La remise, de main à main par-dessus l'étal : au plus fort du geste, la cagette est au milieu des deux, à `HAND_OVER`
	// mètres du sol, au-dessus des cagettes du gradin, son long côté de l'un à l'autre. Chacun en tient le bout de son côté
	// par ses deux grands côtés, à `GRIP` mètres du bout, et se penche au-dessus du plateau jusqu'à `LEAN_MOST` radians, ce
	// qu'il faut pour que ses bras tendus y arrivent
	static HAND_OVER = 1.45;
	static GRIP = .06;
	static LEAN_MOST = .7;

	// Les acheteurs qui attendent à leur poste parlent deux à deux, tournés l'un vers l'autre, chacun son tour de
	// `CHAT[0]` secondes : qui parle bat du bras droit, levé jusqu'à `CHAT[1]` radians, qui écoute hoche la tête de `CHAT[2]`
	// radians. Seul, il regarde le comptoir en se portant d'une jambe sur l'autre, le buste tourné de `CHAT[3]` radians au
	// plus. Ces gestes vont au temps de la scène : arrêtée, la scène les arrête, comme le reste du marché
	static CHATS = { customerFirst: 'customerThird', customerThird: 'customerFirst', customerSecond: 'customerFourth', customerFourth: 'customerSecond' };
	static CHAT = [2.4, -.7, .12, .1];

	// Le demi-accroupi de qui pose ou prend une caisse (PER-22), au plus bas : la part de l'accroupi où descendent cuisses
	// et genoux, et la pente du buste, en radians par part, comme la pose « pose » de la maquette
	static KNEEL = .6;
	static KNEEL_BEND = .35;

	// Le salut, en radians depuis le bras tombant, `[levé, agitation]` : la main qui s'agite monte jusqu'à 25° de la
	// verticale, jamais plus près, pour ne pas passer dans les mèches d'une coiffure longue
	static RAISE = [2.35, .35];

	// Le salut d'au revoir au camion qui repart, en secondes : plus bref que celui de l'arrivée, comme dans la maquette
	// (PER-26, `reste` de 0,7 s en `salut` du POC)
	static FAREWELL = .7;

	// La joie, en secondes, en mètres du modèle et en radians : sa durée, la hauteur des sauts et leur pulsation, les bras
	// levés au-dessus de la tête `[en avant, en dehors]`, le buste rejeté en arrière, et la part du mois où elle part,
	// quand rien ne la date
	static JOY = 1.1;
	static JUMP = .6;
	static HOP = 7;
	static CHEER = [-2.9, .3];
	static LEAN = -.12;
	static JOY_AT = .5;

	// Celui qui salue le camion sur la place et saute de joie au bout de ses pas, et ceux qui saluent puis sautent le mois
	// d'un apport
	static GREETER = 'receiver';
	static PARTNERS = ['associateWest', 'associateEast'];

	// Le temps que prend le passage d'une pose à une autre, en secondes : le corps ne saute pas de l'une à l'autre
	static FADE = .25;

	// La couleur de ce que contient la caisse de chacun, tomates du vendeur, salades, courges et tomates des acheteurs, et ce que
	// cueillent les équipiers dans la maquette
	static CONTENTS = { seller: '#d6452f', customerFirst: '#9ccc65', customerSecond: '#f2b632', customerThird: '#d6452f', customerFourth: '#9ccc65', pickerFirst: '#d6452f', pickerSecond: '#9ccc65', pickerThird: '#f2b632', pickerFourth: '#d6452f' };

	// La fête des salaires, avec un plan, comme dans la maquette (`annee.js:168-191`, `monde.js:383-402`), où l'équipe de la
	// saison (`TownLib::getPlanTeam()`) prend les places dans cet ordre, une par membre : la place, l'ancre d'un modèle du
	// décor (`TownDecor.SPOTS`) ou un point de son repère, `[x, z]` en mètres du modèle, puis ce qu'il y fait et son cap,
	// tourné de `turn` de celui du modèle. Les deux premiers prennent le banc du fond, face à la caméra, la table devant eux ;
	// le troisième se tient au poste du barbecue, face à la cuve ; le quatrième danse au sud de la table, à 1,6 m à l'ouest
	// et 5 m au sud de son milieu dans la maquette. Les quatre places de la maquette passent avant les autres : une petite
	// équipe fait sa fête. Viennent ensuite le banc de devant, le dos à la caméra, puis trois places debout : derrière le
	// banc du fond, face à la caméra, au bout est de la table, celui que le barbecue laisse libre, et au sud, à côté de qui
	// danse. Les attablés restent assis `longer` secondes de plus à leur premier tour,
	// pour que les verres ne se lèvent pas ensemble
	static PARTY = {
		guestFirst: { model: 'table-pique-nique', anchor: 'place3', role: 'table', turn: 0 },
		guestSecond: { model: 'table-pique-nique', anchor: 'place4', role: 'table', turn: 0, longer: .7 },
		guestThird: { model: 'barbecue', anchor: 'poste', role: 'grill', turn: Math.PI },
		guestFourth: { model: 'table-pique-nique', at: [-1.07, 3.33], role: 'dance', turn: .5 },
		guestFifth: { model: 'table-pique-nique', anchor: 'place1', role: 'table', turn: Math.PI, longer: 1.6 },
		guestSixth: { model: 'table-pique-nique', anchor: 'place2', role: 'table', turn: Math.PI, longer: .3 },
		guestSeventh: { model: 'table-pique-nique', at: [0, -2.6], role: 'stand', turn: 0 },
		guestEighth: { model: 'table-pique-nique', at: [3.2, 0], role: 'stand', turn: -Math.PI / 2, longer: 1.4 },
		guestNinth: { model: 'table-pique-nique', at: [1.4, 3.6], role: 'stand', turn: Math.PI, longer: .6 }
	};

	// Les silhouettes de l'équipe sans avatar, par place de `PARTY`, que l'avatar d'un membre remplace : d'abord les quatre
	// que ni celui qui reçoit ni le magasinier, à moins de 40 m de la table, ne portent (`CAST`), puis les deux leurs. Six
	// silhouettes pour neuf places : au-delà de quatre corps anonymes, deux se ressemblent de près
	static GUESTS = ['paysan-a', 'paysan-c', 'paysan-e', 'paysan-f', 'paysan-b', 'paysan-d'];

	// L'attente au plus, en millisecondes, d'un temps libre pour attabler le convive suivant sur son avatar (`seat()`). La
	// boucle de rendu n'en laisse presque jamais, l'échéance fait donc le pas de la table : quelques images dessinées
	// entre deux avatars suffisent à ne pas figer la scène, et neuf convives s'assoient en quelques secondes
	static SEATING = 100;

	// Le modèle dont le milieu est ce que regarde `toward`
	static TABLE = 'table-pique-nique';

	// Les tours de chacun à la fête, `[pose, durée en secondes, cap]`, sur des durées sans rapport pour que le groupe ne batte
	// pas la mesure d'un seul bloc, ceux de la maquette (`annee.js:180-184`). Le cap s'ajoute à celui de la place, ou se
	// tourne vers le milieu de la table (`toward`)
	static FEAST = {
		table: [['table', 2.6], ['toast', 1.3], ['table', 1.9], ['toast', .9]],
		grill: [['grill', 3.1], ['greet', 1.2, 'toward'], ['grill', 2.3], ['glee', .8, 'toward']],
		dance: [['dance', 2.8], ['stand', 1.1], ['glee', 1], ['dance', 1.6, 1]],
		stand: [['stand', 2.9], ['greet', 1.2, 'toward'], ['stand', 2.1], ['glee', .7, 'toward']]
	};

	// La photo de l'équipe (`TownPhoto`), par place de `PARTY` : ce que chacun y fait, et sa place, `[x, z]` en mètres du
	// modèle de la table, quand il quitte la sienne. Tous regardent l'appareil, que la photo pose devant la table, du côté
	// du banc de devant. Les attablés du fond et celui qui grille restent à leur place ; ceux du banc de devant, qui
	// tourneraient le dos à l'appareil, et ceux qui dansent ou se tiennent debout viennent s'accroupir devant la table ou
	// se lever derrière le banc du fond, entre les têtes des attablés. Les accroupis se rangent de part et d'autre du
	// milieu, deux par deux, pour qu'une équipe incomplète reste centrée ; le huitième passe le bras sur l'épaule du
	// septième, à sa droite. Aucun point ne tombe sur un banc ni sur la table
	static PHOTO = {
		guestFirst: { pose: 'toast' },
		guestSecond: { pose: 'toast' },
		guestThird: { pose: 'greet' },
		guestFourth: { at: [-.45, 2.3], pose: 'squat' },
		guestFifth: { at: [.45, 2.3], pose: 'squat' },
		guestSixth: { at: [-1.35, 2.3], pose: 'squat' },
		guestSeventh: { at: [-.6, -2.05], pose: 'hurrah' },
		guestEighth: { at: [.6, -2.05], pose: 'embrace' },
		guestNinth: { at: [1.35, 2.3], pose: 'squat' }
	};

	// Les poses de la fête et de la photo, qu'un modèle téléversé prend toutes une fois avant de s'attabler
	// (`assembleAvatar()`), et la marche qui le mène à sa place sur la photo
	static FEAST_POSES = [...new Set(Object.values(TownPeople.FEAST).flat().map(([pose]) => pose))];
	// La distance, en mètres, sous laquelle on prend sa pose de la photo sans marcher jusqu'à sa place, et l'émotion que
	// chacun y montre
	static PHOTO_STEP = .3;
	static PHOTO_MOOD = 'joyeux';

	static PHOTO_POSES = [...new Set([...Object.values(TownPeople.PHOTO).map(({ pose }) => pose), 'walk'])];

	// La promenade de la présidente (`annee.js:436-476`) : son allure, les 4 m/s de la maquette, la distance de la
	// promenade où elle part vers son banc, le temps qu'elle met à l'atteindre, en secondes, et le nombre de mois que dure
	// un tour, banc compris
	static PRESIDENT_SPEED = 4;
	static BENCH_FORK = 7;
	static BENCH_WALK = 2.2;
	static TERM = 6;

	// Son banc (`TownDecor.SPOTS.banc`) : l'assise, à 0,27 m du modèle (`banc.reference.md`, qui n'en fait pas une ancre),
	// la place de ses hanches, 0,3 m du plateau devant le milieu du banc, et les points `[x, z]` du repère du modèle du banc
	// par lesquels elle en fait le tour. Sa promenade passe derrière le dossier : elle longe le dos du banc jusqu'au-delà de
	// son bout nord, qui finit à x 1,7, revient par-devant et s'avance vers l'assise de face. Le chemin arrondi passe à
	// 0,53 m au moins du banc, au-delà de la demi-largeur de son corps sous le haut des lattes du dossier, 0,43 m. La
	// maquette (`annee.js:444-446`) prenait un point du plateau, que le banc tourné face à l'est met sous son dossier
	static BENCH_SEAT = .27;
	static BENCH_FRONT = .3;
	static BENCH_WAY = [[2.2, -.75], [2.2, .8], [0, .8]];

	// Le salut du marchand, chaque mois, comme dans la maquette (`annee.js:482`) : la part du mois où il commence, à 2,9 s
	// d'un mois de 10 s, sa durée en secondes et le cap où il se tourne. Ce cap se prend sur le plateau et non sur le
	// repère de son lieu, comme ceux de `preside()` et comme à la maquette, qui les donne ainsi
	static DEALER = 'dealer';
	static HAIL = [.29, 1.6, .9];

	// Les poses de la maquette (`acteurs.js:49-80`), composées sur `seat`, qui pose les cuisses sur ce qui les porte, ou sur
	// `stand` : à l'instant `time` et au déphasage `phase`, les angles du buste (`torso`, et sa vrille `twist`), de la tête
	// `[x, y]`, des bras droit et gauche `[x, z]`, des avant-bras `[x, z]` et des jambes, et `lift`, de combien le corps monte,
	// en mètres du modèle. Ce qu'une pose ne donne pas garde ce que pose `seat` ou `stand`, la tête et les avant-bras droits
	static ATTITUDES = {
		// La main en visière, elle cherche des yeux d'un côté puis de l'autre
		lost: (time, phase) => ({ base: 'stand', torso: .05 * Math.sin(time * 1.1 + phase), head: [-.1, 1.05 * Math.sin(time * 1.6 + phase)], right: [-2.45 + .08 * Math.sin(time * 3 + phase), 0], left: [.1, 0], lift: .02 * Math.sin(time * 3.4 + phase) }),
		// Attablé, les avant-bras à plat sur la table, qui balancent l'un contre l'autre
		table: (time, phase) => {
			const sway = .05 * Math.sin(time * 1.3 + phase);
			return { base: 'seat', torso: .1 + .03 * Math.sin(time * 1.1 + phase), head: [-.05, .5 * Math.sin(time * .6 + phase)], right: [-.35 - sway, 0], left: [-.35 + sway, 0], elbows: [[-Math.PI / 2 + .35 + sway, 0], [-Math.PI / 2 + .35 - sway, 0]] };
		},
		// Le verre levé, l'avant-bras gauche resté sur la table
		toast: (time, phase) => ({ base: 'seat', torso: -.05, head: [-.2, .3 * Math.sin(time * 2 + phase)], right: [-2.3 - .15 * Math.sin(time * 8 + phase), -.25], left: [-.35, 0], elbows: [[0, 0], [-Math.PI / 2 + .35, 0]] }),
		// Sur un banc sans table, les coudes un peu écartés, les mains sur les genoux
		bench: (time, phase) => ({ base: 'seat', torso: .12 + .02 * Math.sin(time * 1.1 + phase), head: [-.05, .5 * Math.sin(time * .6 + phase)], right: [-.1, -.1], left: [-.1, .1], elbows: [[-1.3, .45], [-1.3, -.45]] }),
		// Accablée, le buste tombé en avant, les coudes sur les genoux, la tête basse qui dodeline
		slump: (time, phase) => ({ base: 'seat', torso: .3 + .03 * Math.sin(time * 1.3 + phase), head: [.5, .16 * Math.sin(time * 2.1 + phase)], right: [-.8, .1], left: [-.8, -.1], elbows: [[-.25, 0], [-.25, 0]] }),
		// À la grille, un bras retourne ce qui cuit, l'autre reste le long du corps
		grill: (time, phase) => ({ base: 'stand', torso: .2, head: [.25, 0], right: [-1 + .3 * Math.sin(time * 3 + phase), .1 * Math.sin(time * 1.5 + phase)], left: [-.15, 0], lift: .02 * Math.sin(time * 3) }),
		// Balancée d'un pied sur l'autre, les bras en l'air
		dance: (time, phase) => ({ base: 'stand', twist: .5 * Math.sin(time * 2.5 + phase), head: [0, .4 * Math.sin(time * 2.5 + phase)], right: [-2.5, -.45 + .3 * Math.sin(time * 5 + phase)], left: [-2.5, .45 + .3 * Math.sin(time * 5 + phase)], legs: [-.3 * Math.sin(time * 5 + phase), .3 * Math.sin(time * 5 + phase)], lift: .2 * Math.abs(Math.sin(time * 5 + phase)) }),
		// Le bras levé qui balance de part et d'autre d'un angle ouvert vers l'extérieur
		greet: (time, phase) => ({ base: 'stand', torso: -.05, head: [0, .2], right: [-.15, -2.35 - .35 * Math.sin(time * 9 + phase)], left: [0, 0], lift: .03 * Math.sin(time * 9) }),
		// Les deux bras au ciel, à petits sauts
		glee: (time, phase) => {
			const jump = Math.abs(Math.sin(time * 6.5 + phase));
			return { base: 'stand', torso: -.12, right: [-2.9, -.35], left: [-2.9, .35], legs: [-.25 * jump, .25 * jump], lift: .75 * jump };
		},
		// Pour la photo, les deux bras au ciel comme dans la joie (`CHEER`), sans sauter : le saut se figerait en l'air
		hurrah: () => ({ base: 'stand', torso: TownPeople.LEAN, head: [-.1, 0], right: [TownPeople.CHEER[0], -TownPeople.CHEER[1]], left: [TownPeople.CHEER[0], TownPeople.CHEER[1]] }),
		// Accroupi devant la table, les mains sur les genoux, la tête levée vers l'appareil
		squat: () => ({ base: 'crouch', torso: .25, head: [-.3, 0], right: [-.9, .15], left: [-.9, -.15], elbows: [[-.5, 0], [-.5, 0]] }),
		// Le bras droit tendu à l'horizontale sur l'épaule du voisin, l'autre levé
		embrace: () => ({ base: 'stand', torso: 0, head: [-.05, -.25], right: [-.25, -1.45], left: [-2.6, .3], elbows: [[0, 0], [-.4, 0]] })
	};

	// Celle qui salue quand on la clique, par-dessus ce qu'elle fait, et la durée du salut, en secondes (`scenettes.js:96`)
	static WAVER = 'president';
	static WAVE = 2.6;

	// L'émotion de qui reçoit la foudre (`effets.js:238`)
	static STRUCK_MOOD = 'surpris';

	// Le rôle qui jongle quand on le clique, la fiche qu'il ouvre, la durée du jonglage en secondes, puis la couleur de
	// chacune de ses trois balles
	static JUGGLER = 'seller';
	static JUGGLER_PLACE = 'customers';
	static JUGGLE = 4.5;
	static BALLS = ['#d6452f', '#f2b632', '#3f7fbf'];

	// La cascade de la maquette (`scenettes.js:351`), dans le repère du corps monté comme elle : les lancers par seconde, le
	// rayon d'une balle, l'écart entre les mains, la hauteur des mains, celle de l'arc au-dessus d'elles et l'avancée devant le
	// buste. La maquette pose ses balles hors du corps, à un rayon de 0,32 pour des gens grandis de 1,55 (`GENS`) : le rayon
	// se rapporte donc à ce repère, et le produit le grandit de `SCALE`. Les bras montent et redescendent en même temps que les
	// balles grossissent et fondent, sur `JUGGLE_FADE`, `[montée, descente]` en secondes
	static CASCADE = { pace: 1.5, ball: .32 / 1.55, hands: .42, height: 1.25, arc: 5.6, ahead: .5 };
	static JUGGLE_FADE = [.3, .4];

	// Le cahot d'une brouette poussée qu'on clique (`scenettes.js:381`) : sa durée en secondes, puis le roulis en radians et le
	// saut en mètres du modèle, et la fréquence de chacun. Celui qui la pousse ne bouge pas
	static JOLT = { length: .9, roll: .22, rollPace: 21, hop: .45, hopPace: 13 };

	// Celui qui grille, quand le bonhomme de neige prend la place du barbecue (`TownDecor.isSnowed()`), fait ce pas de côté
	// en mètres le long de ses épaules, du côté de la maquette, et attend debout (`scenettes.js:171`)
	static ASIDE = 2.6;

	// Qui se tient sur la route d'une pièce passée parmi les gens (FLX-20) s'en écarte : son pied reste à `YIELD` mètres
	// du centre de la pièce et de sa trainée, son rayon et celui d'une pièce, et il s'écarte puis revient sur les
	// `YIELD_AHEAD` mètres qu'elle roule avant et après lui. La pièce qui roule est dessinée plus grande (`COIN_ROAD`), mais
// sur la tranche, de face elle ne prend guère plus que son rayon de repos : le plancher de FLX-20 suffit
	static YIELD = TownCoins.PERSON * TownPeople.SCALE + TownCoins.RADIUS;
	static YIELD_AHEAD = 24;
	static routePoints = new WeakMap();

	/**
	 * Un point du repère d'un modèle, `[x, z]` en mètres du modèle, rendu en mètres du plateau pour le lieu qui le pose.
	 */
	static getPoint({ at: [x, z], turn, scale }, [modelX, modelZ]) {

		return [
			x + (modelX * Math.cos(turn) + modelZ * Math.sin(turn)) * scale,
			z + (modelZ * Math.cos(turn) - modelX * Math.sin(turn)) * scale
		];

	}

	/**
	 * Le poste d'un rôle, `[pied, point regardé]`. `anchors` rend les ancres d'un modèle du bourg, null quand la cuisson ne
	 * le porte pas : le poste tenu à ce modèle n'existe alors pas, et rend null.
	 */
	static getPost(role, anchors) {

		const post = TownPeople.POSTS[role];

		if(post.place === undefined) {
			return [post.at, post.facing];
		}

		const place = TownScene.PLACES[post.place];
		const anchor = anchors(place.model)?.[post.anchor];

		if(anchor === undefined) {
			return null;
		}

		const [x, , z] = anchor;

		return [
			TownPeople.getPoint(place, [x + post.shift[0], z + post.shift[1]]),
			TownPeople.getPoint(place, [x + post.gaze[0], z + post.gaze[1]])
		];

	}

	/**
	 * Le repère où se lisent les points d'un geste : celui du lieu `place`, ou le plateau.
	 */
	static getFrame({ place }) {
		return (place === undefined) ? { at: [0, 0], turn: 0, scale: 1 } : TownScene.PLACES[place];
	}

	/**
	 * Les sorties de celui qui suit un véhicule, lues des traites de ce véhicule : il part au bout de son trajet de
	 * `length` mètres une fois salué le véhicule arrivé au bout du sien, et regagne son poste une fois salué son départ
	 * (`getCheers()`), comme le producteur de la maquette (POC annee.js:149-157). Il n'a ainsi aucun mois ni aucun droit à
	 * lui : sans traite, il ne bouge pas.
	 */
	static follow(trips, length) {

		const duration = length / TownPeople.SPEED;

		return trips.map(trip => {

			const end = trip.start + trip.duration;

			return TownVehicles.isReturn(trip) ?
				{ start: trip.start + TownPeople.FAREWELL, duration, from: length, to: 0 } :
				{ start: end + TownPeople.SALUTE, duration, from: 0, to: length };

		});

	}

	/**
	 * Confie au magasinier `person` la palette que le tracteur rapporte (`TownVehicles.getCargo()`), qui n'existe qu'avec
	 * lui et le camion : ses sorties (`carry()`), la palette posée dans ses mains (`TownVehicles.placePallet()`), et le
	 * hayon du camion qui se relève dès qu'il l'a prise.
	 */
	static bear(person, vehicles, monthLength) {

		if(vehicles[TownPeople.TRUCK] === undefined || vehicles[TownVehicles.TRACTOR] === undefined) {
			return;
		}

		Object.assign(person, TownPeople.carry(person.at, vehicles, monthLength));
		vehicles[TownVehicles.TRACTOR].bearer = person;
		vehicles[TownPeople.TRUCK].shuts = person.hauls.map(({ lift }) => lift + TownPeople.PALLET_LIFT);

	}

	/**
	 * Confie au gardien `person`, posté dans la baie du dépôt, le chargement de chaque palette que le camion livre
	 * (`TownVehicles.getCargo()`) dans le camion garé le cul contre le rideau, le mois qui précède sa livraison : une
	 * fois le camion arrêté, il se tourne vers la pile, y prend la palette à demi accroupi, la porte à `PALLET_STAND`, à
	 * côté du hayon abattu dans la baie, l'y pose, et rentre à son poste pendant qu'elle glisse dans la caisse et que le
	 * hayon se relève (`TownVehicles.getStock()`). Celle du premier mois est chargée avant l'exercice. Rend `trips`,
	 * `stops`, tourné vers la pile puis vers le hayon, `moves`, et `stocks`, par palette, `{ entry, take, drop, pile }` :
	 * sa prise, sa pose, et d'où elle sort de la pile, `[x, hauteur, z]` en mètres du plateau.
	 */
	static stock(person, vehicles, anchors) {

		const truck = vehicles[TownPeople.TRUCK];
		const tractor = vehicles[TownVehicles.TRACTOR];
		const place = TownScene.PLACES[TownPeople.POSTS[TownPeople.STOCKER].place];
		const { garde, pile } = anchors(place.model);

		if(truck === undefined || tractor === undefined || pile === undefined) {
			return;
		}

		const open = truck.open;
		const [pileAlong, pileHeight] = TownPeople.PALLET_PILE;
		const [pileX, pileZ] = TownPeople.getPoint(place, [pile[0], pile[2] + pileAlong]);
		const stand = TownPeople.getPoint(place, [garde[0] + TownPeople.PALLET_STAND[0], garde[2] + TownPeople.PALLET_STAND[1]]);
		const path = TownMotion.getPath([person.at, stand], TownPeople.BEND);
		const walk = path.length / TownPeople.SPEED;

		const stocks = tractor.cargo.filter(({ pieces }) => pieces > 0).flatMap(entry => {

			// Le camion arrêté au rideau avant de partir livrer, au bout de sa marche arrière : aucun au premier mois
			const docking = truck.trips.findLast(({ start, duration }) => start + duration <= entry.leave);

			if(docking === undefined) {
				return [];
			}

			const docked = docking.start + docking.duration;
			const take = docked + TownPeople.TURN;
			const reached = take + TownPeople.PALLET_LIFT + walk;

			// Il pose tourné vers le hayon, qui s'abat pendant ses pas (`testGuardLoadsThePalletInTheBay()` en tient l'ordre)
			const drop = reached + TownPeople.TURN;

			return [{ entry, docked, take, reached, drop, gate: TownVehicles.getGate(truck, docked) }];

		});

		if(stocks.length === 0) {
			return;
		}

		person.trips = stocks.flatMap(({ take, drop }) => [
			{ path, start: take + TownPeople.PALLET_LIFT, duration: walk, from: 0, to: path.length, wait: 0, arc: null, slip: 0, late: 0 },
			{ path, start: drop + TownPeople.PALLET_SET, duration: walk, from: path.length, to: 0, wait: 0, arc: null, slip: 0, late: 0, home: true }
		]);
		person.path = path;
		person.carries = 'out';
		person.stray = 0;
		person.stops = stocks.flatMap(({ docked, take, reached, drop, gate }) => [
			[docked, take + TownPeople.PALLET_LIFT, 'stand', TownPeople.getHeading(person.at, [pileX, pileZ])],
			[reached, drop + TownPeople.PALLET_SET, 'stand', TownPeople.getHeading(stand, gate)]
		]);
		// Il quitte des yeux le camion à son arrêt au rideau pour se tourner vers la pile : un regard qui finirait pendant ses
		// pas relancerait son demi-tour du cap où il va, et non de celui qu'il a
		person.watches = person.watches.map(([from, to, point]) => [from, Math.min(to, ...stocks.filter(({ docked }) => docked >= from).map(({ docked }) => docked)), point]);
		person.moves = [...person.moves, ...stocks.flatMap(({ take, drop }) => [[take, 'take', TownPeople.PALLET_LIFT], [drop, 'stow', TownPeople.PALLET_SET]])].sort(([first], [second]) => first - second);
		person.stocks = stocks.map(({ entry, take, drop }) => ({ entry, take, drop, pile: [pileX, pileHeight * place.scale, pileZ] }));

		// Le hayon s'abat à l'arrêt et se relève une fois la palette rentrée dans la caisse
		truck.openings = stocks.map(({ docked, drop }) => [docked, drop + TownPeople.PALLET_SET + 2 * open]);
		tractor.stocker = person;

	}

	/**
	 * Les sorties du magasinier posté en `at`, chaque mois où le camion apporte une palette que le tracteur rapporte
	 * (`TownVehicles.getCargo()`), comme dans la maquette (POC annee.js:343-369) : il part de son poste au début du mois
	 * par `TENDER_WAY`, se tient derrière le hayon (`TownVehicles.getDrop()`), y soulève la palette, la porte tout droit
	 * jusqu'au flanc de la remorque arrêtée au quai, l'y pose, à demi accroupi chaque fois, s'en écarte jusqu'à
	 * `PALLET_AWAY` et rentre à son poste par l'entrée de `TENDER_WAY`. Il part avec la palette quand la remorque
	 * s'arrête, au plus tôt quand elle est au bout du hayon et qu'il y est arrivé. Rend `path`, `trips`, chacune sur son
	 * chemin, `stops`, tourné vers la palette qu'il prend puis vers sa place sur la remorque, `moves`, `bare`, l'aller et
	 * l'écart qu'il fait les mains vides, et `hauls`, par palette, `{ entry, leave, lift, put, back }` : la sortie du
	 * tracteur, son départ, sa prise, sa pose et son retour au poste, en secondes, que la palette suit
	 * (`TownVehicles.getLoad()`).
	 */
	static carry(at, vehicles, monthLength) {

		const tractor = vehicles[TownVehicles.TRACTOR];
		const [takeX, takeZ] = TownVehicles.getDrop(vehicles[TownPeople.TRUCK], TownVehicles.UNLOAD_PALLET[0]);
		const [stopX, stopZ] = TownVehicles.getStop(vehicles[TownPeople.TRUCK]);
		const path = TownMotion.getPath([at, ...TownPeople.TENDER_WAY, [takeX, takeZ]], TownPeople.BEND);
		const walk = path.length / TownPeople.SPEED;

		const hauls = tractor.cargo.filter(({ pieces }) => pieces > 0).map(entry => {

			// Sur la droite qui va de la place de la palette sur la remorque au hayon, à `PALLET_FLANK` de l'axe de la remorque,
			// puis il s'en écarte jusqu'à `PALLET_AWAY` avant qu'elle reparte
			const [slotX, slotZ, yaw] = TownVehicles.getSlot(tractor, entry.load);
			const toward = Math.hypot(takeX - slotX, takeZ - slotZ);
			const [alongX, alongZ] = [(takeX - slotX) / toward, (takeZ - slotZ) / toward];
			const across = Math.abs(alongX * Math.sin(yaw) + alongZ * Math.cos(yaw));
			const flank = [slotX + alongX * TownPeople.PALLET_FLANK / across, slotZ + alongZ * TownPeople.PALLET_FLANK / across];
			const away = TownPeople.PALLET_AWAY;

			const carried = TownMotion.getPath([[takeX, takeZ], flank], TownPeople.BEND);
			const clear = TownMotion.getPath([flank, away], TownPeople.BEND);
			const home = TownMotion.getPath([at, TownPeople.TENDER_WAY[0], away], TownPeople.BEND);
			const carrying = carried.length / TownPeople.SPEED;

			// Il soulève la palette pour partir avec elle quand la remorque s'arrête, au plus tôt quand elle est au bout du
			// hayon et, parti au début du mois, à son arrivée derrière lui. Il y arrive de `TURN` en avance, le temps de se
			// tourner vers le camion à l'arrêt
			const month = Math.floor(entry.leave / monthLength) * monthLength;
			const lift = Math.max(entry.ready, entry.load - TownPeople.PALLET_LIFT, month + walk + TownPeople.TURN);
			const put = lift + TownPeople.PALLET_LIFT + carrying;
			const leave = Math.max(month, lift - walk - TownPeople.TURN);

			return {
				entry,
				leave,
				reached: leave + walk,
				lift,
				put,
				back: put + TownPeople.PALLET_SET + (clear.length + home.length) / TownPeople.SPEED,
				carried,
				clear,
				home,
				gate: TownPeople.getHeading([takeX, takeZ], [stopX, stopZ]),
				slot: TownPeople.getHeading(flank, [slotX, slotZ])
			};

		});

		// `slip` garde le pas d'une traite à l'autre, sur des chemins qui ne comptent pas leurs distances du même départ
		const trips = hauls.flatMap(({ leave, lift, put, carried, clear, home }) => [
			{ path, start: leave, duration: walk, from: 0, to: path.length },
			{ path: carried, start: lift + TownPeople.PALLET_LIFT, duration: carried.length / TownPeople.SPEED, from: 0, to: carried.length },
			{ path: clear, start: put + TownPeople.PALLET_SET, duration: clear.length / TownPeople.SPEED, from: 0, to: clear.length },
			{ path: home, start: put + TownPeople.PALLET_SET + clear.length / TownPeople.SPEED, duration: home.length / TownPeople.SPEED, from: home.length, to: 0, home: true }
		]);

		let slip = 0;
		let reached = 0;

		trips.forEach(trip => {
			slip += reached - trip.from;
			Object.assign(trip, { wait: 0, arc: null, slip, late: 0 });
			reached = trip.to;
		});

		return {
			path,
			trips,
			stops: hauls.flatMap(({ reached, lift, put, gate, slot }) => [
				[reached, lift + TownPeople.PALLET_LIFT, 'stand', gate],
				[put, put + TownPeople.PALLET_SET, 'stand', slot]
			]),
			moves: hauls.flatMap(({ lift, put }) => [[lift, 'take', TownPeople.PALLET_LIFT], [put, 'stow', TownPeople.PALLET_SET]]),
			bare: hauls.flatMap(({ leave, reached, put, clear }) => [[leave, reached], [put + TownPeople.PALLET_SET, put + TownPeople.PALLET_SET + clear.length / TownPeople.SPEED]]),
			carries: 'out',
			stray: 0,
			hauls: hauls.map(({ entry, leave, lift, put, back }) => ({ entry, leave, lift, put, back }))
		};

	}

	/**
	 * Le chargement de `crates` caisses dans la camionnette arrêtée à la porte du hangar à `docked`, ses portes arrière
	 * s'ouvrant en `open` secondes, par celui qui charge (`DOCK`) : il vient de son poste (`POSTS.loader`), prend chaque pile
	 * au tas, la pose dans la camionnette, et rentre à son poste après la dernière. Ses piles sont les plus petites qui
	 * tiennent avant le départ, une caisse par aller quand le temps à quai le permet, `HAND_PILE` au plus. Rend, chacune
	 * sur son chemin comme celles du magasinier (`carry()`), ses `trips`, `stops`, `moves`, `bare`, `held`, `[instant,
	 * caisses dans ses mains]` à chaque changement, `taken`, `[instant, caisses]` prises au tas, `left`, l'instant où il
	 * part, `back`, celui où il est rentré, et `end`, où les portes arrière sont refermées.
	 */
	static getLoading(docked, crates, open) {

		const { at: post } = TownPeople.POSTS.loader;
		const { take, drop, around } = TownPeople.DOCK;
		const toVan = TownPeople.getHeading(take, drop);
		const loading = { trips: [], stops: [], moves: [], bare: [], held: [], taken: [], end: docked, left: null, back: null };
		const walking = path => path.length / TownPeople.SPEED;

		const out = TownMotion.getPath([post, ...around, take], TownPeople.BEND);
		const carried = TownMotion.getPath([take, drop], TownPeople.BEND);
		const toPile = TownPeople.getHeading(take, TownHarvest.PILE);
		const carrying = walking(carried);

		// La camionnette repart à la fin de son arrêt à la porte (`TownVehicles.RUNS`), et `open` est sa part `OPEN` du mois
		const leaves = docked + (TownVehicles.RUNS[1][1][0] - TownVehicles.RUNS[1][0][1]) * open / TownVehicles.OPEN;

		// Il part quand la camionnette recule, pour être au tas juste après son arrêt
		let time = docked + TownPeople.BEHIND - walking(out);

		const reached = time + walking(out);
		const round = TownPeople.FETCH + carrying + TownPeople.STOW + carrying;
		// La plus petite pile qui finit avant le départ ; `HAND_MOST` caisses en piles de `HAND_PILE` y finissent toujours
		// (`People.t.php`), le repli ne sert qu'à une charge qui dépasserait ce budget
		const pile = Array.from({ length: TownPeople.HAND_PILE }, (_, index) => index + 1).find(size => reached + Math.ceil(crates / size) * round + open <= leaves - TownPeople.DOCK_MARGIN) ?? TownPeople.HAND_PILE;
		const counts = Array.from({ length: Math.ceil(crates / pile) }, (_, index) => Math.min(pile, crates - index * pile));

		loading.trips.push({ path: out, start: time, duration: walking(out), from: 0, to: out.length });
		loading.bare.push([time, reached]);

		loading.left = time;
		time = reached;

		for(const count of counts) {

			loading.stops.push([time, time + TownPeople.FETCH, 'stand', toPile]);
			loading.moves.push([time, 'take', TownPeople.FETCH]);
			loading.taken.push([time + TownPeople.FETCH / 2, count]);
			loading.held.push([time + TownPeople.FETCH / 2, count]);

			time += TownPeople.FETCH;

			loading.trips.push({ path: carried, start: time, duration: carrying, from: 0, to: carried.length });

			time += carrying;

			loading.stops.push([time, time + TownPeople.STOW, 'stand', toVan]);
			loading.moves.push([time, 'stow', TownPeople.STOW]);
			loading.held.push([time + TownPeople.STOW / 2, 0]);

			time += TownPeople.STOW;

			// Il revient au tas, pour la pile suivante ou pour rentrer
			loading.trips.push({ path: carried, start: time, duration: carrying, from: carried.length, to: 0 });
			loading.bare.push([time, time + carrying]);

			time += carrying;

		}

		// Les portes se referment une fois qu'il est revenu au tas : plus tôt, elles le balaieraient
		loading.end = time + open;

		loading.trips.push({ path: out, start: time, duration: walking(out), from: out.length, to: 0, home: true });
		loading.bare.push([time, time + walking(out)]);

		loading.back = time + walking(out);

		return loading;

	}

	/**
	 * Le déchargement au marché `market` de `crates` caisses par le second vendeur (`SELLER_SECOND`), de la camionnette
	 * arrivée à `arrival`, garée portes vers l'étal, ses portes s'ouvrant en `open` secondes : il part de son poste
	 * (`market.second`) une fois la camionnette arrêtée, prend chaque pile au bord de la camionnette comme celui qui charge la
	 * pose au hangar (`getLoading()`), la porte à l'étal, y pose ses caisses une à une, et rentre à son poste après la
	 * dernière. Rend ses `trips`, `stops`, `moves`, `bare` et `held`, `stows`, les instants où une pose monte l'étal, `left`,
	 * l'instant où il part, `back`, celui où il est rentré, et `end`, où les portes sont refermées.
	 */
	static getUnloading(market, arrival, crates, open) {

		const [vanX, vanZ] = TownVehicles.ROUTES[TownVehicles.VAN].idle;
		const drop = [vanX + TownPeople.UNLOAD_DROP, vanZ];
		const axis = [drop[0] + TownPeople.UNLOAD_AXIS, vanZ];
		const way = TownMotion.getPath([market.second, axis, drop], 0);
		const carried = TownMotion.getPath([drop, axis, market.stack], 0);
		const home = TownMotion.getPath([market.second, market.stack], 0);
		const toVan = TownPeople.getHeading(drop, [vanX, vanZ]);
		const toStall = TownPeople.getHeading(market.stack, market.depose);
		const walking = path => path.length / TownPeople.SPEED;

		// Il arrive au bord de la camionnette ses portes ouvertes, et pas avant son arrêt
		const left = Math.max(arrival, arrival + open - walking(way));
		const unloading = { trips: [], stops: [], moves: [], bare: [], held: [], stows: [], left, back: 0, end: 0 };

		let time = left;

		unloading.trips.push({ path: way, start: time, duration: walking(way), from: 0, to: way.length });
		unloading.bare.push([time, time + walking(way)]);

		time += walking(way);

		for(let rest = crates; rest > 0; rest -= TownPeople.HAND_PILE) {

			const count = Math.min(rest, TownPeople.HAND_PILE);

			// Le geste attend que le corps soit tourné vers ce qu'il prend
			unloading.stops.push([time, time + TownPeople.TURN + TownPeople.FETCH, 'stand', toVan]);
			unloading.moves.push([time + TownPeople.TURN, 'take', TownPeople.FETCH]);
			unloading.held.push([time + TownPeople.TURN + TownPeople.FETCH / 2, count]);

			time += TownPeople.TURN + TownPeople.FETCH;

			unloading.trips.push({ path: carried, start: time, duration: walking(carried), from: 0, to: carried.length });

			time += walking(carried);

			// Les portes se referment quand il pose la dernière pile, loin d'elles
			if(rest <= TownPeople.HAND_PILE) {
				unloading.end = time + open;
			}

			unloading.stops.push([time, time + TownPeople.TURN + count * TownPeople.STOW, 'stand', toStall]);
			time += TownPeople.TURN;

			for(let placed = 1; placed <= count; placed++) {

				unloading.moves.push([time, 'stow', TownPeople.STOW]);
				unloading.held.push([time + TownPeople.STOW / 2, count - placed]);
				unloading.stows.push(time + TownPeople.STOW / 2);

				time += TownPeople.STOW;

			}

			const [path, length] = (rest > TownPeople.HAND_PILE) ? [carried, carried.length] : [home, home.length];

			unloading.trips.push({ path, start: time, duration: walking(path), from: length, to: 0, home: (path === home) });
			unloading.bare.push([time, time + walking(path)]);

			time += walking(path);

		}

		unloading.back = time;

		return unloading;

	}

	/**
	 * Confie à celui qui charge, `person`, les chargements de la camionnette `van` (`getLoading()`), dans l'ordre de ses
	 * traites : ses sorties, chacune sur son chemin, et le pas qu'il garde de l'une à l'autre, comme le magasinier. Sa
	 * brouette reste à son poste tant qu'il en est parti (`away`).
	 */
	static load(person, van) {

		const loadings = van.openings.map(([docked], index) => TownPeople.getLoading(docked, van.crates[index], van.open));

		TownPeople.gather(person, loadings);

		person.away = loadings.map(({ left, back }) => [left, back]);
		person.carries = 'out';

	}

	/**
	 * Confie au second vendeur, `person`, les déchargements de la récolte `harvest` (`getUnloading()`), et pour chaque
	 * cagette qu'un acheteur emporte, `sales` (`trade()`), une caisse qu'il apporte de sa réserve à l'étal (`getRestock()`).
	 * Il en prend autant qu'il y a de cagettes emportées à remplacer, au plus tard en partant : une à la fois tant que la
	 * suite tient encore dans le mois, sinon il prend aussi celles des acheteurs suivants, qu'il pose chacune après leur
	 * départ, `HAND_PILE` au plus, que sa pile ne montre pas au-delà. Il ne part jamais à moins d'une seconde d'un
	 * déchargement, qu'il laisserait à moitié, et rentre à son poste dans la part `SHOPPING` du mois de la vente, où l'arrêt
	 * du mois le trouve : une vente qui n'y tient pas ne se regarnit pas. Il porte à l'aller du déchargement comme au retour
	 * de la réserve (`carries`), les mains vides sur ses traites `bare`.
	 */
	static unload(person, market, harvest, sales, monthLength) {

		const unloadings = (harvest === null) ? [] : harvest.loads.flatMap(({ unloading }) => (unloading === null) ? [] : [unloading]).sort((first, second) => first.left - second.left);
		const restocks = [];
		let free = -Infinity;

		// Une sortie pour les ventes de `batch`, partie au plus tôt à `from`, après tout déchargement qu'elle toucherait,
		// qu'ils se chevauchent ou non. Dans l'ordre de leurs départs, la sortie repoussée après l'un ne peut buter que sur
		// un suivant : un précédent qu'elle ne touchait pas finissait avant qu'elle parte, et elle ne fait que reculer, ou
		// partait après qu'elle rentre, comme tous les suivants, et rien ne l'a repoussée
		const plan = (batch, from) => {

			let restock = TownPeople.getRestock(market, batch, Math.max(from, batch[0].taken));

			for(const { left, back } of unloadings) {
				if(left - 1 < restock.back && back + 1 > restock.left) {
					restock = TownPeople.getRestock(market, batch, Math.max(restock.left, back + 1));
				}
			}

			return restock;

		};

		for(let first = 0; first < sales.length;) {

			const month = Math.floor(sales[first].left / monthLength);
			const close = (month + TownPeople.SHOPPING[1]) * monthLength;
			const end = sales.findLastIndex(({ left }) => Math.floor(left / monthLength) === month);

			// La plus petite sortie après laquelle le reste du mois tient encore en une seule, l'une et l'autre d'une pile au
			// plus. Quand rien ne tient, un déchargement occupant la fin du mois, les dernières ventes du mois se laissent, et
			// non les premières
			let chosen = null;

			for(let last = end; last >= first && chosen === null; last--) {

				for(let to = Math.max(first, last - TownPeople.HAND_PILE); to <= Math.min(last, first + TownPeople.HAND_PILE - 1) && chosen === null; to++) {

					const restock = plan(sales.slice(first, to + 1), free);
					const rest = (to === last) ? restock : plan(sales.slice(to + 1, last + 1), restock.back);

					if(rest.back <= close) {
						chosen = { restock, to, last };
					}

				}

			}

			if(chosen === null) {
				first = end + 1;
				continue;
			}

			restocks.push(chosen.restock);
			free = chosen.restock.back;
			first = (chosen.to === chosen.last) ? end + 1 : chosen.to + 1;

		}

		TownPeople.gather(person, [...restocks, ...unloadings]);

		person.carries = 'both';

	}

	/**
	 * La sortie du second vendeur qui regarnit l'étal du marché `market` pour les ventes `batch`, `{ taken, left }`, l'instant
	 * où l'acheteur a la cagette en mains et celui où il repart du comptoir : de son poste à la réserve, à partir de `start`,
	 * où il prend une caisse par vente, tourné vers la pile, puis à son poste de pose (`market.stack`), où il les pose une à
	 * une tourné vers l'étal, comme les caisses du déchargement, chacune une fois son acheteur reparti, et retour. Rend ses
	 * `trips`, `stops`, `moves`, `bare` et `held` (`gather()`), `left`, l'instant où il part, `back`, celui où il est
	 * rentré, et `stows`, les milieux de ses poses.
	 */
	static getRestock(market, batch, start) {

		const fetch = TownMotion.getPath([market.second, market.reserve], 0);
		const carried = TownMotion.getPath([market.reserve, market.stack], 0);
		const home = TownMotion.getPath([market.second, market.stack], 0);
		const walking = path => path.length / TownPeople.SPEED;
		const restock = { trips: [], stops: [], moves: [], bare: [], held: [], stows: [], left: start, back: 0 };
		let time = start;

		restock.trips.push({ path: fetch, start: time, duration: walking(fetch), from: 0, to: fetch.length });
		restock.bare.push([time, time + walking(fetch)]);
		time += walking(fetch);

		// Le geste attend que le corps soit tourné vers ce qu'il prend ou vers où il pose
		restock.stops.push([time, time + TownPeople.TURN + TownPeople.FETCH, 'stand', TownPeople.getHeading(market.second, market.reserve)]);
		restock.moves.push([time + TownPeople.TURN, 'take', TownPeople.FETCH]);
		restock.held.push([time + TownPeople.TURN + TownPeople.FETCH / 2, batch.length]);
		time += TownPeople.TURN + TownPeople.FETCH;

		restock.trips.push({ path: carried, start: time, duration: walking(carried), from: 0, to: carried.length });
		time += walking(carried);

		const arrived = time;

		time += TownPeople.TURN;

		batch.forEach(({ left }, rank) => {

			time = Math.max(time, left);

			restock.moves.push([time, 'stow', TownPeople.STOW]);
			restock.held.push([time + TownPeople.STOW / 2, batch.length - rank - 1]);
			restock.stows.push(time + TownPeople.STOW / 2);

			time += TownPeople.STOW;

		});

		restock.stops.push([arrived, time, 'stand', TownPeople.getHeading(market.stack, market.depose)]);

		restock.trips.push({ path: home, start: time, duration: walking(home), from: home.length, to: 0, home: true });
		restock.bare.push([time, time + walking(home)]);

		restock.back = time + walking(home);

		return restock;

	}

	/**
	 * Pose sur `person` les traites, arrêts, gestes et caisses tenues de chacune de ses sorties, `outings`, dans l'ordre, et le
	 * pas qu'il garde de l'une à l'autre (`load()`, `unload()`).
	 */
	static gather(person, outings) {

		for(const key of ['trips', 'stops', 'moves', 'bare', 'held']) {
			person[key] = outings.flatMap(outing => outing[key]);
		}

		person.trips.sort((first, second) => first.start - second.start);
		person.stops.sort(([first], [second]) => first - second);
		person.moves.sort(([first], [second]) => first - second);
		person.held.sort(([first], [second]) => first - second);

		// Les mains vides avant la première sortie
		person.held.unshift([-Infinity, 0]);

		let slip = 0;
		let reached = 0;

		person.trips.forEach(trip => {
			slip += reached - trip.from;
			Object.assign(trip, { wait: 0, arc: null, slip, late: 0 });
			reached = trip.to;
		});

		person.stray = 0;

	}

	/**
	 * Le marché posé par les ancres du modèle des clients (`anchors`, `getPost()`), en mètres du plateau : `spots`, les deux
	 * places du comptoir, `stall` et `bend`, où le vendeur garnit l'étal et par où il y va, `stack` et `reserve`, où le
	 * second vendeur pose sur l'étal ce qu'il décharge ou apporte et prend à sa réserve (`MARKET`), `second`, son poste, et
	 * `depose`, le milieu des caisses de l'étal (`TownHarvest.stall`). Null quand la cuisson ne porte pas le modèle.
	 */
	static getMarket(anchors) {

		const place = TownScene.PLACES[TownPeople.POSTS[TownPeople.SELLER].place];
		const found = anchors(place.model);

		if(found === null) {
			return null;
		}

		const read = ([anchor, [shiftX, shiftZ]]) => TownPeople.getPoint(place, [found[anchor][0] + shiftX, found[anchor][2] + shiftZ]);

		return {
			spots: TownPeople.MARKET.spots.map(read),
			stall: read(TownPeople.MARKET.stall),
			stack: read(TownPeople.MARKET.stack),
			bend: read(TownPeople.MARKET.bend),
			reserve: read(TownPeople.MARKET.reserve),
			second: read([TownPeople.POSTS[TownPeople.SELLER_SECOND].anchor, TownPeople.POSTS[TownPeople.SELLER_SECOND].shift]),
			depose: read(['depose', [0, 0]])
		};

	}

	/**
	 * Le nombre d'acheteurs de chaque mois, d'après `sold`, le montant vendu de chacun (`TownSales.getAmounts()`) : de
	 * `SHOPPERS[0]` à `SHOPPERS[1]` au prorata du plus fort, aucun un mois sans vente.
	 */
	static getShoppers(sold) {

		const most = Math.max(0, ...sold);
		const [least, top] = TownPeople.SHOPPERS;

		return sold.map(amount => (amount > 0) ? least + Math.round((top - least) * amount / most) : 0);

	}

	/**
	 * Le marché de l'exercice de `months` mois, sur le vendeur et les acheteurs de `people` déjà postés : le vendeur sert
	 * les acheteurs de chaque mois de ventes (`getShoppers()`), l'un après l'autre. Chacun vient de son poste à sa
	 * place du comptoir, choisit, reçoit la cagette que le vendeur prend sous l'étal et lui tend, recule en se retournant,
	 * paie tourné vers la pile des clients, et rentre la poser à son poste. Le vendeur se tourne vers la place qu'il sert.
	 * Pose dans `people` les traites du vendeur et de chacun comme celles de celui qui charge (`load()`), sur leurs propres
	 * chemins, et rend ses ventes dans l'ordre des départs du comptoir, `{ taken, left }` : l'instant où l'acheteur a la
	 * cagette en mains, et celui où il repart (`unload()`).
	 */
	static trade(people, market, sold, months, monthLength) {

		const seller = people[TownPeople.SELLER];
		const counter = TownPeople.CHOICE + TownPeople.STOW + TownPeople.TEND;
		const visit = counter + TownPeople.BACK_STEP / TownPeople.LADEN_SPEED + TownPeople.LADEN_TURN + TownPeople.PAY;
		const pile = TownScene.PLACES[TownPeople.POSTS[TownPeople.SELLER].place].pile;
		const shoppers = TownPeople.CUSTOMERS.filter(role => people[role] !== undefined);

		// Le chemin de chacun à sa place du comptoir, selon son rang dans le mois, et le temps de le faire
		const paths = shoppers.map((role, rank) => TownMotion.getPath([people[role].at, market.spots[rank % market.spots.length]], 0));
		const walks = paths.map(path => path.length / TownPeople.SPEED);
		const homes = paths.map(path => (path.length - TownPeople.BACK_STEP) / TownPeople.LADEN_SPEED);

		// Rentré, il se tourne encore vers son poste, cagette en mains (`LADEN_TURN`) : c'est tourné que l'arrêt du mois doit le
		// trouver
		const settles = homes.map(home => home + TownPeople.LADEN_TURN);
		const sales = [];

		TownPeople.getShoppers(sold).forEach((wanted, month) => {

			const [first, last] = TownPeople.SHOPPING.map(share => (month + share) * monthLength);

			const from = first;
			const to = last - visit;

			// Les arrivées au comptoir de `count` acheteurs, également espacées, du premier qui peut être parti de chez lui au
			// dernier qui peut y être rentré dans le mois. Les bouts se pondèrent sans soustraction, pour que le premier et le
			// dernier tombent exactement sur leur borne, que `fits()` relit sous la même forme
			const getArrivals = count => {
				const earliest = Math.max(from, first + walks[0]);
				const latest = Math.min(to, last - visit - settles[count - 1]);
				return Array.from({ length: count }, (_, rank) => (count === 1) ? (earliest + latest) / 2 : earliest * ((count - 1 - rank) / (count - 1)) + latest * (rank / (count - 1)));
			};
			const fits = count => getArrivals(count).every((arrival, rank, arrivals) => (rank === 0 || arrival - arrivals[rank - 1] >= TownPeople.SLOT) && arrival >= from && arrival <= to && arrival >= first + walks[rank] && arrival <= last - visit - settles[rank]);

			let count = Math.min(wanted, shoppers.length);

			while(count > 0 && fits(count) === false) {
				count--;
			}

			getArrivals(count).forEach((arrival, rank) => {

				const person = people[shoppers[rank]];
				const path = paths[rank];
				const spot = market.spots[rank % market.spots.length];
				const walk = walks[rank];
				const handed = arrival + TownPeople.CHOICE + TownPeople.STOW;
				const turned = handed + TownPeople.TEND;
				const step = TownPeople.BACK_STEP / TownPeople.LADEN_SPEED;
				const paid = turned + step;
				const leave = paid + TownPeople.LADEN_TURN + TownPeople.PAY;
				const back = homes[rank];

				person.trips.push(
					{ path, start: arrival - walk, duration: walk, from: 0, to: path.length },
					{ path, start: turned, duration: step, from: path.length, to: path.length - TownPeople.BACK_STEP },
					{ path, start: leave, duration: back, from: path.length - TownPeople.BACK_STEP, to: 0, home: true }
				);

				person.stops.push(
					[arrival, turned, 'stand', TownPeople.getHeading(spot, seller.at)],
					[paid, leave, 'stand', TownPeople.getHeading(path.at(path.length - TownPeople.BACK_STEP), pile)]
				);

				// La remise et la prise sous l'étal nomment celui avec qui elles se font : la cagette passe de main à main entre
				// eux deux (`handOver()`), et le vendeur la prend remplie de ce que l'acheteur emporte
				person.moves.push([arrival, 'choose', TownPeople.CHOICE], [handed, 'receive', TownPeople.TEND, TownPeople.SELLER], [paid + TownPeople.LADEN_TURN, 'pay', TownPeople.PAY], [leave + back, 'stow', TownPeople.STOW]);
				person.outings.push([arrival - walk, leave + back]);
				person.backward.push([turned, paid]);
				person.laden.push([turned, leave + back + TownPeople.STOW]);

				seller.moves.push([arrival + TownPeople.CHOICE, 'take', TownPeople.STOW, shoppers[rank]], [handed, 'tend', TownPeople.TEND, shoppers[rank]]);
				seller.watches.push([arrival, turned, spot]);
				sales.push({ taken: turned, left: leave });

			});

		});

		// Comme pour celui qui charge, `slip` garde le pas d'une traite à l'autre, sur des chemins qui ne comptent pas leurs
		// distances du même départ ; les gestes et les regards se lisent dans l'ordre de leurs débuts
		for(const role of [TownPeople.SELLER, ...TownPeople.CUSTOMERS]) {

			const person = people[role];

			if(person === undefined) {
				continue;
			}

			let slip = 0;
			let reached = 0;

			person.trips.sort((first, second) => first.start - second.start).forEach(trip => {
				slip += reached - trip.from;
				Object.assign(trip, { wait: 0, arc: null, slip, late: 0 });
				reached = trip.to;
			});

			person.stops.sort(([first], [second]) => first - second);
			person.moves.sort(([first], [second]) => first - second);
			person.watches.sort(([first], [second]) => first - second);
			person.outings.sort(([first], [second]) => first - second);
			person.carries = (role === TownPeople.SELLER) ? 'hands' : 'bought';

		}

		return sales.sort((first, second) => first.left - second.left);

	}

	/**
	 * Les paiements de l'exercice, `{ start, from }` : l'instant où la pièce part des mains d'un acheteur de `people`
	 * (`trade()`), au milieu de son geste, et `[x, y, z]`, ses mains, devant lui à hauteur de la cagette, en mètres du plateau.
	 */
	static getPayments(people) {

		return TownPeople.CUSTOMERS.filter(role => people[role] !== undefined).flatMap(role => {

			const person = people[role];

			return person.moves.filter(([, kind]) => kind === 'pay').map(([start]) => {
				const { x, z, heading } = TownPeople.placeAt(person, start + TownPeople.PAY / 2);
				const [ahead, height] = TownPeople.PAY_HANDS;
				return { start: start + TownPeople.PAY / 2, from: [x + Math.sin(heading) * ahead, height, z + Math.cos(heading) * ahead] };
			});

		}).sort((first, second) => first.start - second.start);

	}

	/**
	 * Les caisses que celui qui charge, `person`, tient à l'instant `time`, `[dans ses mains, dans sa brouette]`, et s'il
	 * a laissé sa brouette à son poste (`getLoading()`).
	 */
	static getHeld({ held, away }, time) {

		const [, hands] = held.findLast(([at]) => at <= time);

		return { hands, isAway: away.some(([from, to]) => time >= from && time < to) };

	}

	/**
	 * Le passage entre deux postes par lequel une allée du nord se rejoint, en abscisse : suivie telle quelle, elle peut
	 * mener dans le pousseur rangé à un poste. Null si l'allée ne passe pas la rangée, ou si ce passage sort de sa largeur
	 * (`GATE_REACH`) : le chemin quitterait la terre pour aller d'une allée à une autre qui n'est pas dessinée.
	 */
	static getGate(alley) {

		if(alley.length < 3 || alley[1][1] >= alley[0][1]) {
			return null;
		}

		// L'allée ondule dès la route : c'est à la rangée qu'elle se compare, pas à son départ
		const [x] = alley[1];
		const posts = TownPeople.PUSHERS.map(role => TownPeople.POSTS[role].at[0]);
		const gates = posts.slice(1).map((post, index) => (post + posts[index]) / 2);
		const nearest = gates.reduce((best, gate) => (Math.abs(gate - x) < Math.abs(best - x)) ? gate : best);

		return (Math.abs(nearest - x) <= TownPeople.GATE_REACH) ? nearest : null;

	}

	/**
	 * Le trajet du pousseur `role` (`PUSHERS`), en points du bourg : de son poste droit au sud jusqu'à la file `rank` de la route
	 * du champ, la sienne sauf mention contraire, puis sur elle jusqu'à `reach`, l'abscisse de l'allée où il va, dans l'onde de
	 * la route (`TownField.getWaving()`).
	 */
	static getHaul(role, reach, rank = TownPeople.GESTURES[role].lane) {

		const [[x, z]] = TownPeople.getPost(role, null);
		const lane = TownField.getBarrowLane(rank);

		return [[x, z], ...TownField.getWaving([x, lane], reach)];

	}

	/**
	 * Le tour d'un équipier du champ dessiné (`PICK`), recommencé tout au long de l'exercice à partir de `offset` secondes,
	 * sur un trajet de `length` mètres fait au pas de tous : `trips`, l'aller et le retour de chaque tour, `crouches`,
	 * `[début, fin]` où il cueille, `moves`, la pose de sa caisse au bout de l'aller, et `bare`, `[début, fin]` des tours
	 * qui commencent dans un mois sans récolte, qu'il fait debout et les mains vides. Un tour se juge entier au mois où il
	 * commence : celui qui déborde sur le mois suivant ne lâche pas sa caisse en chemin. `picking` dit, mois par mois, si
	 * le champ dessiné est en récolte (`TownField.getPicking()`). `laps` est le début de chaque tour.
	 */
	static pick(offset, length, picking, monthLength) {

		const [crouch, put, rest] = TownPeople.PICK;
		const walk = length / TownPeople.SPEED;
		const lap = crouch + walk + put + walk + rest;
		const laps = Array.from({ length: Math.floor((picking.length * monthLength - offset) / lap) }, (_, index) => offset + index * lap);
		const isPicking = start => picking[Math.floor(start / monthLength)];

		return {
			laps,
			trips: laps.flatMap(start => [
				{ start: start + crouch, duration: walk, from: 0, to: length, wait: 0 },
				{ start: start + crouch + walk + put, duration: walk, from: length, to: 0, wait: 0 }
			]),
			crouches: laps.filter(isPicking).map(start => [start, start + crouch]),
			moves: laps.filter(isPicking).map(start => [start + crouch + walk, 'stow', put]),
			bare: laps.filter(start => isPicking(start) === false).map(start => [start, start + lap])
		};

	}

	/**
	 * Les traites des pousseurs (`PUSHERS`), une liste par pousseur dans leur ordre, pendant les semaines de récolte `weeks`
	 * (`TownField.getHarvestedBeds()`) : chacun va de son poste à une planche, par sa file de la route du champ (`getHaul()`)
	 * puis l'allée, charge `LOAD` secondes, revient, décharge autant et souffle `REST` secondes à son poste. Il va à la
	 * planche de la semaine où il y arrive, récoltée à ce moment-là, et un aller dure bien des semaines de l'exercice. Sans
	 * semaine qui tombe juste, il prend la plus proche, et il ne part pas hors récolte pour une récolte qu'il devancerait ou
	 * manquerait. Parti pendant une récolte, il y va même si elle a fini à son arrivée. Le temps se joue par pas de
	 * `SWEEP_STEP` : à chaque pas, le premier rentré part si, sur toute sa traite, retournements compris, sa brouette reste à
	 * `BARROW_CLEAR` de celles des traites déjà parties et à `PARKED_CLEAR` de celles des rentrés, et attend à son poste sinon, sans
	 * se faire doubler. Sur une même allée, personne ne croise donc personne : celui qui rentre tient sa traite, l'autre attend.
	 * Les caisses arrivent au tas à chaque dépôt sans l'attendre.
	 * `end` est la fin de l'exercice, en secondes : chacun est rentré et retourné à cet instant (`SETTLE`), quitte à faire
	 * demi-tour en route, sans sortie de moins de `CUT_LEAST` secondes. Chaque aller porte sa planche, `bed`, et chaque
	 * retour `home`, qui le tient à son poste à l'arrivée (`getStep()`). `van` est la camionnette (`TownVehicles.plan()`), dont les heures
	 * sont fixées d'avance par les ventes : un pousseur attend à son poste plutôt que de la trouver sur son chemin (`getVanLines()`).
	 */
	static loop(weeks, end, van = null) {

		if(weeks.length === 0) {
			return TownPeople.PUSHERS.map(() => []);
		}

		const pushers = TownPeople.PUSHERS.map(role => ({ role, paths: new Map(), choices: new Map(), trips: [], ready: weeks[0].start, home: -Infinity }));
		const getWeekAt = time => weeks.findIndex(({ start, end: until }) => time >= start && time < until);

		// Sa file puis l'allée, sur chaque file du sud au nord en commençant par la sienne, puis les mêmes par le passage entre
		// deux postes (`getGate()`), qui reprend l'allée au point d'après s'il y en a un, et finit en face de son bout sinon. Une à
		// la fois, le premier chemin venu étant le bon le plus souvent, et la route du champ étant longue à onduler
		const getRoute = (role, alley, choice) => {

			const { lane } = TownPeople.GESTURES[role];
			const rank = [lane, ...[3, 2, 1, 0].filter(other => other !== lane)][choice % 4];

			if(choice < 4) {
				return [...TownPeople.getHaul(role, alley[0][0], rank), ...alley.slice(1)];
			}

			const gate = TownPeople.getGate(alley);

			return [...TownPeople.getHaul(role, gate, rank), [gate, (alley.length > 3) ? TownPeople.GATE_NORTH : alley[2][1]], ...alley.slice(3)];

		};

		const keys = weeks.map(({ alley }) => alley.join());

		const getPath = ({ role, paths, choices }, week) => {

			const { alley } = weeks[week];
			const key = keys[week];

			if(paths.has(key) === false) {

				// Le premier chemin qui ne frôle aucun poste. S'il n'y en a pas, sa file et l'allée : il ne part que si le pousseur de ce
				// poste est dehors et n'est pas rentré avant lui, ce qu'une allée seule ne permet jamais. Passé ses quatre premiers
				// points, une allée est trop loin des postes pour y changer quoi que ce soit : une planche plus profonde n'a rien à chercher
				const near = alley.slice(0, 4);
				const nearKey = near.join();

				if(choices.has(nearKey) === false) {

					const isClear = path => TownPeople.PUSHERS.every(other => other === role || getParked(getSweep(path, path.length), other) === -1);
					const count = (TownPeople.getGate(near) === null) ? 4 : 8;
					let choice = 0;

					while(choice < count && isClear(TownMotion.getPath(getRoute(role, near, choice), TownPeople.BEND)) === false) {
						choice++;
					}

					choices.set(nearKey, (choice < count) ? choice : 0);

				}

				paths.set(key, TownMotion.getPath(getRoute(role, alley, choices.get(nearKey)), TownPeople.BEND));

			}

			return paths.get(key);

		};

		// La semaine dont il rejoint la planche en partant à `time`, -1 s'il reste à son poste
		const getWeek = (pusher, time) => {

			const leaving = getWeekAt(time);
			const next = (leaving !== -1) ? leaving : weeks.findIndex(({ start }) => start > time);

			if(next === -1) {
				return -1;
			}

			if(leaving === -1 && weeks[next].start - time > getPath(pusher, next).length / TownPeople.SPEED) {
				return -1;
			}

			// Chaque planche a son chemin et sa durée : la bonne est celle de la semaine la plus proche de l'arrivée par son chemin
			const getLag = week => {
				const arrival = time + getPath(pusher, week).length / TownPeople.SPEED;
				return Math.max(0, weeks[week].start - arrival, arrival - weeks[week].end);
			};

			let arriving = next;
			let lag = getLag(next);

			for(let week = next + 1; week < weeks.length && lag > 0; week++) {

				const weekLag = getLag(week);

				if(weekLag < lag) {
					arriving = week;
					lag = weekLag;
				}

			}

			return (leaving === -1 && lag > 0) ? -1 : arriving;

		};

		// Une traite pas à pas, l'aller, le chargement puis le retour : le pousseur et le bout de sa brouette, qu'il pousse
		// devant lui dans le sens où il marche. Une traite part et arrive au ralenti (`TownMotion.ease()`)
		const sweeps = new Map();
		let sweepId = 0;

		const getSweep = (path, length) => {

			const lengths = sweeps.get(path) ?? new Map();

			sweeps.set(path, lengths);

			if(lengths.has(length) === false) {

				const duration = length / TownPeople.SPEED;
				const walked = 2 * duration + TownPeople.LOAD;

				const getDistance = time => {

					const isBack = time >= duration + TownPeople.LOAD;
					const share = isBack ? 1 - TownMotion.ease(Math.min(1, (time - duration - TownPeople.LOAD) / duration), TownMotion.RAMP) : TownMotion.ease(Math.min(1, time / duration), TownMotion.RAMP);

					return length * share;

				};

				const getLine = time => {

					const place = path.at(getDistance(time));
					const heading = TownPeople.getWalking(place[2], (time >= duration + TownPeople.LOAD) ? -1 : 1);

					return [place[0], place[1], place[0] + Math.sin(heading) * TownPeople.BARROW_AHEAD, place[1] + Math.cos(heading) * TownPeople.BARROW_AHEAD, 0];

				};

				lengths.set(length, { id: sweepId++, duration, walked, count: Math.ceil((walked + TownPeople.TURN) / TownPeople.SWEEP_STEP) + 1, path, getDistance, getLine, lines: [], marks: [], swing: null, quarters: null, parked: new Map() });

			}

			return lengths.get(length);

		};

		// Le pousseur et sa brouette au pas `index` d'une traite, lus au besoin : deux traites loin l'une de l'autre n'en regardent que
		// quelques-uns, et une traite barrée s'arrête au premier qui touche
		const getLineAt = (sweep, index) => {

			sweep.lines[index] ??= sweep.getLine(index * TownPeople.SWEEP_STEP);

			return sweep.lines[index];

		};

		// Il se retourne au bout de l'aller, vers son poste, puis à son poste, pour se ranger face au sud, et un virage serré fouette sa
		// brouette de la même façon : son bout saute d'un pas à l'autre, jusque dans les files et les passages voisins, sans
		// qu'aucun pas ne le voie y passer. Il tient alors tout le cercle autour de lui
		const getMark = (sweep, index) => {

			if(sweep.marks[index] === undefined) {

				const { duration, walked, count } = sweep;
				const line = getLineAt(sweep, index);
				const getLeap = at => Math.hypot(getLineAt(sweep, at)[2] - getLineAt(sweep, at - 1)[2], getLineAt(sweep, at)[3] - getLineAt(sweep, at - 1)[3]);
				const time = index * TownPeople.SWEEP_STEP;
				const isTurning = (time >= duration - TownPeople.SWEEP_STEP && time <= duration + TownPeople.LOAD + TownPeople.SWEEP_STEP) || time >= walked - TownPeople.SWEEP_STEP;
				const isWhipped = (index > 0 && getLeap(index) > TownPeople.WHIP) || (index < count - 1 && getLeap(index + 1) > TownPeople.WHIP);

				sweep.marks[index] = (isTurning || isWhipped) ? [line[0], line[1], line[0] + .01, line[1], TownPeople.BARROW_AHEAD] : line;

			}

			return sweep.marks[index];

		};

		// La plus courte distance entre deux segments, celui des brouettes
		const clamp = value => Math.min(1, Math.max(0, value));
		const getGap = (first, second) => {

			// Appelée des dizaines de milliers de fois au chargement de la scène, elle ne déstructure rien : ni tableau, ni allocation
			const ux = first[2] - first[0];
			const uz = first[3] - first[1];
			const vx = second[2] - second[0];
			const vz = second[3] - second[1];
			const wx = first[0] - second[0];
			const wz = first[1] - second[1];
			const a = ux * ux + uz * uz;
			const b = ux * vx + uz * vz;
			const c = vx * vx + vz * vz;
			const d = ux * wx + uz * wz;
			const e = vx * wx + vz * wz;
			const determinant = a * c - b * b;

			let s = (determinant > 1e-9) ? clamp((b * e - c * d) / determinant) : 0;
			let t = (b * s + e) / c;

			if(t < 0) {
				t = 0;
				s = clamp(-d / a);
			} else if(t > 1) {
				t = 1;
				s = clamp((b - d) / a);
			}

			return Math.hypot(wx + s * ux - t * vx, wz + s * uz - t * vz) - first[4] - second[4];

		};

		// La traite `first` part `shift` pas après `second` : se touchent-elles. Le même couple revient souvent au même décalage
		const clashes = new Map();
		const doClash = (first, second, shift) => {

			const key = first.id+'/'+second.id+'/'+shift;

			if(clashes.has(key) === false) {

				const until = Math.min(first.count, second.count - shift);
				let isClashing = false;

				// Ce qu'il reste de trop au-delà de `SWEEP_FAR` laisse sauter les pas qu'il faut pour le faire, à deux qui se rapprochent à leur allure la plus vive
				const closing = 2 * TownPeople.SWEEP_MOST * TownPeople.SPEED * TownPeople.SWEEP_STEP;
				let index = 0;

				while(index < until && isClashing === false) {

					const firstLine = getLineAt(first, index);
					const secondLine = getLineAt(second, index + shift);
					const gap = Math.max(Math.abs(firstLine[0] - secondLine[0]), Math.abs(firstLine[1] - secondLine[1])) - TownPeople.SWEEP_FAR;

					if(gap > 0) {
						index += Math.max(1, Math.floor(gap / closing));
					} else {
						isClashing = getGap(getMark(first, index), getMark(second, index + shift)) < TownPeople.BARROW_CLEAR;
						index++;
					}

				}

				clashes.set(key, isClashing);

			}

			return clashes.get(key);

		};

		// Sa brouette d'un cap à l'autre, dans le sens du plus court comme `placeAt()`
		const toHeading = line => Math.atan2(line[2] - line[0], line[3] - line[1]);
		const getArc = (x, z, from, to) => {

			const turn = Math.atan2(Math.sin(to - from), Math.cos(to - from));
			const count = Math.ceil(Math.abs(turn) / .2);

			return Array.from({ length: count + 1 }, (_, share) => {
				const at = from + turn * share / Math.max(1, count);
				return [x, z, x + Math.sin(at) * TownPeople.BARROW_AHEAD, z + Math.cos(at) * TownPeople.BARROW_AHEAD, 0];
			});

		};

		// Ce que sa brouette balaie au bout de l'aller, en se tournant vers son poste puis vers le chemin du retour : ce passage
		// se juge contre un rentré, qui ne bouge pas, sur l'arc et non sur le cercle
		const getSwing = ({ getLine, duration, path }) => {

			const [x, z] = getLine(duration);
			const headings = [toHeading(getLine(duration - TownPeople.SWEEP_STEP)), TownPeople.getHeading([x, z], path.at(0)), toHeading(getLine(duration + TownPeople.LOAD + TownPeople.SWEEP_STEP))];

			return headings.slice(1).flatMap((heading, index) => getArc(x, z, headings[index], heading));

		};

		// Sa place et son cap à chaque quart de pas d'une traite, lus une fois pour les trois autres postes : l'indice où ils commencent
		const quarter = TownPeople.SWEEP_STEP / 4;
		const arm = [0, 0, 0, 0, 0];
		const getQuarter = (sweep, index) => {

			sweep.quarters ??= new Float64Array(3 * (Math.ceil(sweep.walked / quarter) + 2)).fill(NaN);

			const at = 3 * index;

			if(Number.isNaN(sweep.quarters[at])) {

				const line = sweep.getLine(index * quarter);

				sweep.quarters[at] = line[0];
				sweep.quarters[at + 1] = line[1];
				sweep.quarters[at + 2] = toHeading(line);

			}

			return at;

		};

		// Rentré, il tient son poste, sa brouette devant lui : le dernier pas de `sweep` qui entre dans ce qu'il occupe, -1 sinon
		const getParked = (sweep, role) => {

			if(sweep.parked.has(role) === false) {

				const [[x, z]] = TownPeople.getPost(role, null);
				const post = [x, z, x, z + TownPeople.BARROW_AHEAD, 0];

				// Dans un virage, le bout de la brouette balaie bien plus vite que le pousseur ne marche : un pas de traite le sauterait, et
				// un demi-tour serré sauterait même ce quart de pas, d'où l'arc entre deux. Pas d'arc au bout de l'aller, où `getSwing()` dit
				// par où il se retourne. Le balayage s'arrête avant le dernier pas : il s'y range à son poste, à chaque retour, quel que soit le chemin
				const isOnPost = index => {

					const at = getQuarter(sweep, index);
					const heading = sweep.quarters[at + 2];
					const isTurning = (index * quarter < sweep.duration + TownPeople.LOAD && (index + 1) * quarter >= sweep.duration + TownPeople.LOAD);
					// L'arc de `getArc()`, sans rien allouer : ce balayage revient à chaque quart de pas, pour chaque poste
					const toward = isTurning ? heading : sweep.quarters[getQuarter(sweep, index + 1) + 2];
					const turn = Math.atan2(Math.sin(toward - heading), Math.cos(toward - heading));
					const count = Math.ceil(Math.abs(turn) / .2);

					arm[0] = sweep.quarters[at];
					arm[1] = sweep.quarters[at + 1];

					for(let share = 0; share <= count; share++) {

						const angle = heading + turn * share / Math.max(1, count);

						arm[2] = arm[0] + Math.sin(angle) * TownPeople.BARROW_AHEAD;
						arm[3] = arm[1] + Math.cos(angle) * TownPeople.BARROW_AHEAD;

						if(getGap(arm, post) < TownPeople.PARKED_CLEAR) {
							return true;
						}

					}

					return false;

				};

				// Loin du poste, sa brouette ne l'atteint pas, quel que soit son cap : `gap` mètres de trop laissent sauter le temps de les faire, à
				// son allure la plus vive. Une traite de fin d'exercice est à refaire à chaque seconde, et elle passe presque tout son temps loin
				let last = Math.ceil((sweep.walked - TownPeople.SWEEP_STEP) / quarter) - 1;

				while(last >= 0) {

					const at = getQuarter(sweep, last);
					const atZ = sweep.quarters[at + 1];
					const gap = Math.hypot(sweep.quarters[at] - x, atZ - Math.min(z + TownPeople.BARROW_AHEAD, Math.max(z, atZ))) - TownPeople.PARKED_REACH;

					if(gap > 1e-6) {
						last -= Math.max(1, Math.floor(gap / (TownPeople.SWEEP_MOST * TownPeople.SPEED * quarter)));
					} else if(isOnPost(last)) {
						break;
					} else {
						last--;
					}

				}

				sweep.swing ??= getSwing(sweep);

				const swing = sweep.swing.some(line => getGap(line, post) < TownPeople.PARKED_CLEAR) ? Math.ceil((sweep.duration + TownPeople.LOAD) / TownPeople.SWEEP_STEP) : -1;

				sweep.parked.set(role, Math.max(swing, (last < 0) ? -1 : Math.ceil(last * quarter / TownPeople.SWEEP_STEP)));

			}

			return sweep.parked.get(role);

		};

		// Un rentré peut repartir avant que la traite n'arrive sur lui, mais on le tient pour rangé : son départ ne se devine pas
		const isParkedOn = (pusher, sweep, step) => pushers.some(other => {

			if(other === pusher) {
				return false;
			}

			const last = getParked(sweep, other.role);

			return last !== -1 && step + last >= other.home;

		});

		let taken = [];
		const steps = Math.ceil((end - weeks[0].start) / TownPeople.SWEEP_STEP);
		const vanLines = TownPeople.getVanLines(van, weeks[0].start, steps);

		// La traite `sweep`, partie au pas `step`, trouve-t-elle la camionnette sur son chemin
		const doMeetVan = (sweep, step) => {

			for(let index = 0; index < sweep.count; index++) {

				const lines = vanLines.get(step + index);

				if(lines === undefined) {
					continue;
				}

				// Au bout de l'aller, la brouette balaie tout le tour du pousseur. Ailleurs, le fouet d'un virage serré (`getMark()`) retarderait des traites sans rapprocher aucune brouette de sa caisse
				const time = index * TownPeople.SWEEP_STEP;
				const place = (time >= sweep.duration - TownPeople.SWEEP_STEP && time <= sweep.duration + TownPeople.LOAD + TownPeople.SWEEP_STEP) ? getMark(sweep, index) : getLineAt(sweep, index);

				if(lines.some(line => getGap(place, line) < TownPeople.VAN_CLEAR)) {
					return true;
				}

			}

			return false;

		};

		for(let step = 0; step < steps; step++) {

			const time = weeks[0].start + step * TownPeople.SWEEP_STEP;
			const ready = pushers.filter(pusher => pusher.ready <= time).sort((first, second) => first.ready - second.ready);

			taken = taken.filter(({ sweep, step: from }) => from + sweep.count > step);

			for(const pusher of ready) {

				const week = getWeek(pusher, time);

				if(week === -1) {
					continue;
				}

				// Le bourg s'arrête au dernier soir de l'exercice, clôture comprise : parti sans pouvoir rentrer, il y resterait sur
				// la route, sa brouette devant lui. Il fait donc demi-tour à temps, et ne part plus s'il lui reste moins d'un demi-repos
				if(end - time <= TownPeople.REST / 2) {
					continue;
				}

				const path = getPath(pusher, week);
				const whole = path.length / TownPeople.SPEED;
				const most = Math.min(whole, (end - TownPeople.SETTLE - time - TownPeople.LOAD) / 2);

				// Un demi-tour barré par une traite qui rentre se fait plus tôt, avant de la croiser. Sa durée se prend à la seconde : à
				// chaque pas de la fin d'exercice, sinon, une longueur nouvelle et toute sa traite à refaire
				const durations = (most < whole) ? [most, .75 * most, .5 * most].map(Math.floor).filter(candidate => candidate >= TownPeople.CUT_LEAST) : [most];
				const duration = durations.find(candidate => {
					const candidateSweep = getSweep(path, candidate * TownPeople.SPEED);
					return taken.some(other => doClash(candidateSweep, other.sweep, step - other.step)) === false && isParkedOn(pusher, candidateSweep, step) === false && doMeetVan(candidateSweep, step) === false;
				});

				if(duration === undefined) {

					// Barré par une traite ou par la camionnette, il garde son tour : ceux qui ont soufflé après lui ne le doublent pas, sans quoi les plus courts
					// passeraient toujours et il resterait planté toute l'année. Barré par un poste occupé, il ne retient personne : ce
					// poste ne se libère que si son pousseur part
					if(durations.length > 0 && isParkedOn(pusher, getSweep(path, durations[0] * TownPeople.SPEED), step) === false) {
						break;
					}

					continue;

				}

				const length = duration * TownPeople.SPEED;
				const sweep = getSweep(path, length);

				taken.push({ sweep, step });

				pusher.trips.push(
					{ start: time, duration, from: 0, to: length, path, bed: weeks[week].bed },
					{ start: time + duration + TownPeople.LOAD, duration, from: length, to: 0, path, home: true }
				);

				pusher.ready = time + 2 * (duration + TownPeople.LOAD) + TownPeople.REST;
				pusher.home = step + sweep.count;

			}

		}

		return pushers.map(({ trips }) => trips);

	}

	/**
	 * Où est la caisse de la camionnette `van` à chaque pas de `SWEEP_STEP` qui suit `from`, tant qu'elle roule : `[pas, segments]`, un segment
	 * par position prise pendant ce pas. Elle fait jusqu'à 7 m en un pas, là où un pousseur en fait moins de 1 : un seul instant la laisserait passer à travers lui.
	 */
	static getVanLines(van, from, steps) {

		const lines = new Map();

		if(van === null) {
			return lines;
		}

		const samples = [-.5, -.25, 0, .25, .5];

		for(const { start, duration } of van.trips) {

			const first = Math.max(0, Math.floor((start - from) / TownPeople.SWEEP_STEP));
			const last = Math.min(steps, Math.ceil((start + duration - from) / TownPeople.SWEEP_STEP));

			for(let step = first; step <= last; step++) {

				lines.set(step, samples.map(sample => {

					const [[x, z, yaw]] = TownVehicles.placeAt(van, from + (step + sample) * TownPeople.SWEEP_STEP);
					const [alongX, alongZ] = [Math.cos(yaw) * TownPeople.VAN_REACH, -Math.sin(yaw) * TownPeople.VAN_REACH];

					return [x - alongX, z - alongZ, x + alongX, z + alongZ, 0];

				}));

			}

		}

		return lines;

	}

	/**
	 * Les traites de `person` prêtes à jouer. L'arc d'une traite se lit du cap qu'avait la personne juste avant elle, que les traites
	 * d'avant donnent déjà. `slip` cumule ce que les arcs d'avant ont ajouté au chemin, et ce que fait sauter le passage d'un chemin à un
	 * autre, qui ne compte pas ses distances du même départ, pour que le pas ne saute pas d'une traite à l'autre. `free` est la fin de
	 * la traite d'avant, que son retard a pu repousser au-delà du départ prévu. Une traite se fait sur le trajet de la personne, sauf
	 * celle qui porte le sien (`preside()`).
	 */
	static prepareTrips(person) {

		let slip = 0;
		let free = -Infinity;
		let reached = 0;

		person.trips = person.trips.map(trip => ({ path: person.path, ...trip, arc: null, slip: 0, late: 0 }));
		person.trips.forEach(trip => {

			trip.start = Math.max(trip.start, free);
			trip.arc = TownPeople.getArc(person, trip);
			slip += reached - trip.from;
			trip.slip = slip;

			if(trip.arc !== null) {
				slip += Math.sign(trip.to - trip.from) * (trip.arc.walked - trip.arc.length);
				trip.late = trip.duration * Math.max(0, trip.arc.walked / (TownPeople.HASTE * trip.arc.length) - 1);
				trip.duration += trip.late;
			}

			free = trip.start + trip.duration;
			reached = trip.to;

		});

	}

	/**
	 * Les retours d'un véhicule à sa place de repos, `[début, fin, [x, z]]`, en secondes, avec l'endroit où il s'arrête :
	 * ce qu'une personne regarde depuis son poste, `WATCH` secondes depuis son arrivée.
	 */
	static watch(vehicle) {

		return vehicle.trips
			.filter(trip => TownVehicles.isReturn(trip))
			.map(({ start, duration }) => {
				const [x, z] = TownVehicles.placeAt(vehicle, start + duration)[0];
				return [start + duration, start + duration + TownPeople.WATCH, [x, z]];
			});

	}

	/**
	 * La place d'un équipier à la fête des salaires (`PARTY`), sur le décor tel qu'il se pose avec un plan : `at`, `facing`,
	 * `seat`, la hauteur de l'assise de la table en mètres du modèle de la personne, et `stops`, ses tours (`FEAST`) d'un
	 * bout à l'autre des `length` secondes de l'exercice, `[début, fin, pose, cap]`. Sous `prefers-reduced-motion`, il tient
	 * son premier tour tout l'exercice. Null quand la cuisson ne porte pas l'ancre où il se tient.
	 */
	static feast(role, anchors, length, isMoving) {

		const { model, anchor = null, at: point = null, role: part, turn, longer = 0 } = TownPeople.PARTY[role];
		const placed = (slug => {
			const [x, z, spotTurn] = TownDecor.getSpot(TownDecor.SPOTS[slug], false);
			return { at: [x, z], turn: spotTurn, scale: TownDecor.SPOTS[slug].scale };
		});

		const frame = placed(model);
		const found = (anchor === null) ? null : anchors(model)?.[anchor];

		if(found === undefined) {
			return null;
		}

		const at = TownPeople.getPoint(frame, (found === null) ? point : [found[0], found[2]]);
		const heading = frame.turn + turn;
		const toward = TownPeople.getHeading(at, placed(TownPeople.TABLE).at);
		const steps = TownPeople.FEAST[part].map(([pose, duration, cap = 0]) => [pose, duration, (cap === 'toward') ? toward : heading + cap]);

		const stops = [];

		if(isMoving) {

			for(let time = 0, index = 0; time < length; index++) {

				const [pose, duration, cap] = steps[index % steps.length];
				const lasting = duration + ((index === 0) ? longer : 0);

				stops.push([time, time + lasting, pose, cap]);
				time += lasting;

			}

		} else {
			stops.push([0, Infinity, steps[0][0], steps[0][2]]);
		}

		return {
			at,
			facing: [at[0] + Math.sin(heading), at[1] + Math.cos(heading)],
			seat: (found === null) ? 0 : found[1] * frame.scale / TownPeople.SCALE,
			aside: (part === 'grill') ? [-Math.cos(heading) * TownPeople.ASIDE, Math.sin(heading) * TownPeople.ASIDE] : null,
			stops
		};

	}

	/**
	 * La place d'un équipier sur la photo de l'équipe (`PHOTO`) : `at`, `heading`, tourné vers l'appareil, `seat` comme
	 * `feast()` et `pose`. Qui reste à sa place de la fête la garde, y compris le pas de côté de celui qui grille quand le
	 * bonhomme de neige prend la place du barbecue (`snowed`). Null quand la cuisson ne porte pas l'ancre de sa place.
	 */
	static photo(role, anchors, snowed) {

		const feasted = TownPeople.feast(role, anchors, 0, false);

		if(feasted === null) {
			return null;
		}

		const { at: point = null, pose } = TownPeople.PHOTO[role];
		const spot = TownDecor.SPOTS[TownPeople.TABLE];
		const [x, z, turn] = TownDecor.getSpot(spot, false);

		if(point !== null) {
			return { at: TownPeople.getPoint({ at: [x, z], turn, scale: spot.scale }, point), heading: turn, seat: 0, pose };
		}

		const [asideX, asideZ] = (snowed && feasted.aside !== null) ? feasted.aside : [0, 0];

		return { at: [feasted.at[0] + asideX, feasted.at[1] + asideZ], heading: turn, seat: feasted.seat, pose };

	}

	/**
	 * Ce que `placeAt()` rend pour qui va à sa place `posed` de la photo (`photo()`), depuis `placed`, où il se tenait, à la
	 * part `share` du chemin : il y marche, tourné vers elle, puis y prend sa pose, sourire aux lèvres. Qui en est déjà à
	 * moins de `PHOTO_STEP` mètres la prend sur place, sans un pas.
	 */
	static getPosed(placed, { at: [toX, toZ], heading, pose }, share) {

		const along = MapScene.smooth(0, 1, share);
		const length = Math.hypot(toX - placed.x, toZ - placed.z);
		const walking = (share < 1 && length > TownPeople.PHOTO_STEP);

		return {
			...placed,
			x: placed.x + (toX - placed.x) * along,
			z: placed.z + (toZ - placed.z) * along,
			heading: walking ? TownPeople.getHeading([placed.x, placed.z], [toX, toZ]) : heading,
			pose: walking ? 'walk' : pose,
			phase: length * along * TownPeople.STRIDE,
			carry: false,
			kneel: 0,
			salute: 0,
			raise: 0,
			jump: 0,
			cheer: 0,
			tend: 0,
			point: 0,
			bow: 0,
			partner: null,
			mood: TownPeople.PHOTO_MOOD,
			waiting: 0,
			fade: null
		};

	}

	/**
	 * Le tour de la présidente, recommencé tous les `TERM` mois d'un bout à l'autre des `length` secondes de l'exercice,
	 * celui de la maquette (`annee.js:454-476`) : elle va et vient sur `path`, sa promenade, s'arrête à chaque bout pour
	 * chercher des yeux, puis passe par un second chemin jusqu'à son banc, posé par `bench` (`[x, z, cap]`), s'y assied, y
	 * reste accablée ce qui reste du tour, se lève et revient à son poste. Rend `trips`, chacune sur son chemin (`path`),
	 * `stops`, ses arrêts `[début, fin, pose, cap]`, et `seat`, la hauteur de l'assise du banc en mètres de son modèle.
	 */
	static preside(path, [benchX, benchZ, benchTurn], benchScale, months, monthLength) {

		const ends = path.length;
		const seat = [benchX + Math.sin(benchTurn) * TownPeople.BENCH_FRONT, benchZ + Math.cos(benchTurn) * TownPeople.BENCH_FRONT];
		const [forkX, forkZ] = path.at(TownPeople.BENCH_FORK);
		const frame = { at: [benchX, benchZ], turn: benchTurn, scale: benchScale };
		const bench = TownMotion.getPath([[forkX, forkZ], ...TownPeople.BENCH_WAY.map(point => TownPeople.getPoint(frame, point)), seat], TownPeople.BEND);

		const walk = (on, from, to, duration = Math.abs(to - from) / TownPeople.PRESIDENT_SPEED) => ({ on, from, to, duration });
		const halt = (pose, duration, heading) => ({ pose, duration, heading });

		const term = [
			walk(path, 0, ends),
			halt('lost', 2.5, 1.2),
			walk(path, ends, ends / 2),
			halt('lost', 1.5, -2),
			halt('stand', .7, 2.6),
			walk(path, ends / 2, ends),
			halt('lost', 2, 0),
			walk(path, ends, 0),
			halt('lost', 4, 1.6),
			walk(path, 0, ends),
			halt('lost', 2, -1),
			walk(path, ends, TownPeople.BENCH_FORK),
			walk(bench, 0, bench.length, TownPeople.BENCH_WALK),
			halt('stand', .5, benchTurn),
			halt('bench', 1.1, benchTurn),
			halt('slump', 0, benchTurn),
			halt('bench', 1, benchTurn),
			// Debout avant de repartir, comme à l'arrivée : le passage d'une pose à l'autre (`FADE`) se fait sur place, et non
			// en marche, où les jambes encore assises passeraient dans le devant de l'assise
			halt('stand', .5, benchTurn),
			walk(bench, bench.length, 0, TownPeople.BENCH_WALK),
			walk(path, TownPeople.BENCH_FORK, 0)
		];

		// Accablée sur son banc tout ce que le reste du tour ne prend pas
		const period = TownPeople.TERM * monthLength;

		term.find(({ pose }) => pose === 'slump').duration = period - term.reduce((sum, { duration }) => sum + duration, 0);

		const trips = [];
		const stops = [];

		for(let start = 0; start < months * monthLength; start += period) {

			let time = start;

			for(const { on, from, to, pose, duration, heading } of term) {

				if(on === undefined) {
					stops.push([time, time + duration, pose, heading]);
				} else {
					trips.push({ path: on, start: time, duration, from, to, wait: 0 });
				}

				time += duration;

			}

		}

		return { trips, stops, seat: TownPeople.BENCH_SEAT * benchScale / TownPeople.SCALE };

	}

	/**
	 * Le salut du marchand (`HAIL`), chaque mois de l'exercice : `moves`, le bras levé, et `stops`, le cap où il se tourne.
	 * Le mois d'un équipement, il le fait vers la remorque du tracteur `tractor`, le temps qu'elle arrive et que la caisse y
	 * saute (`TownVehicles.getCargo()`), sans se déplacer : la remorque s'arrête à moins d'une seconde.
	 */
	static hail(months, monthLength, at, tractor) {

		const [share, duration, heading] = TownPeople.HAIL;
		const fetches = (tractor === undefined) ? [] : tractor.cargo.filter(({ equipment }) => equipment);

		const gestures = Array.from({ length: months }, (_, month) => {

			const entry = fetches.find(({ fetch }) => Math.floor(fetch / monthLength) === month);

			return (entry === undefined) ?
				[(month + share) * monthLength, heading] :
				[entry.appear, TownPeople.getHeading(at, TownVehicles.placeAt(tractor, entry.fetch)[1])];

		});

		return {
			moves: gestures.map(([start]) => [start, 'salute', duration]),
			stops: gestures.map(([start, facing]) => [start, start + duration, 'stand', facing])
		};

	}

	/**
	 * Chaque personne du bourg : sa silhouette, son poste, les traites de ce qu'elle fait dans l'exercice, ce qu'elle
	 * regarde et les gestes qu'elle fait à son poste. `vehicles` est ce que rend `TownVehicles.plan()` : un rôle tenu à un
	 * véhicule absent n'existe pas, et celui qui suit ou sert un véhicule sort avec lui. `occasions` donne les mois d'une
	 * paie (`pay`) et ceux d'un apport des associés (`contribution`), comptés depuis 0, et `harvest` la récolte
	 * (`TownHarvest`), sans laquelle personne ne pousse de brouette. `drawnField` dit si le bourg montre le champ dessiné :
	 * avec lui, les équipiers y cueillent ; sans lui, l'équipe de la saison, `team` (`TownLib::getPlanTeam()`), fait la
	 * fête des salaires (`feast()`), un convive par entrée, et `guest` porte son rang dans `team`, que `mount()` lit pour
	 * monter son avatar. `sold` est le montant vendu de chaque mois (`TownSales.getAmounts()`), qui fait venir les
	 * acheteurs au marché (`trade()`). `isMoving` à faux ne planifie aucune sortie ni aucun geste.
	 */
	static plan(vehicles, anchors, months, monthLength, isMoving, occasions = { pay: [], contribution: [] }, harvest = null, drawnField = true, team = [], sold = []) {

		const people = {};

		// Les pousseurs se décalent l'un sur l'autre : leurs tours se lisent ensemble, avant le leur
		const weeks = (harvest === null) ? null : harvest.weeks;
		const hauls = (weeks !== null && isMoving) ? TownPeople.loop(weeks, months * monthLength, vehicles[TownVehicles.VAN] ?? null) : TownPeople.PUSHERS.map(() => []);
		const hauled = Object.fromEntries(TownPeople.PUSHERS.map((role, index) => [role, hauls[index]]));

		for(const [role, slug] of Object.entries(TownPeople.CAST)) {

			const { vehicle = null, rolling = false } = TownPeople.POSTS[role];

			if(vehicle !== null && (vehicles[vehicle] === undefined || (rolling && vehicles[vehicle].trips.length === 0))) {
				continue;
			}

			const post = TownPeople.getPost(role, anchors);

			if(post === null) {
				continue;
			}

			// Les équipiers ne cueillent qu'au champ dessiné : avec un plan, c'est l'équipe de la saison qui est aux salaires
			if(drawnField === false && TownPeople.GESTURES[role]?.picks !== undefined) {
				continue;
			}

			const [at, facing] = post;
			const person = TownPeople.getPerson(slug, at, facing, isMoving);

			if(role === TownPeople.DEALER && isMoving) {
				Object.assign(person, TownPeople.hail(months, monthLength, at, vehicles[TownVehicles.TRACTOR]));
			}

			if(Object.hasOwn(TownPeople.WATCHES, role) && vehicles[TownPeople.WATCHES[role]] !== undefined) {
				person.watches = TownPeople.watch(vehicles[TownPeople.WATCHES[role]]);
			}

			if(TownPeople.SALUTES.includes(role)) {
				person.moves = person.watches.map(([start]) => [start, 'salute', TownPeople.SALUTE]);
			}

			if(role === TownPeople.TENDER) {
				TownPeople.bear(person, vehicles, monthLength);
			}

			if(role === TownPeople.STOCKER) {
				TownPeople.stock(person, vehicles, anchors);
			}

			if(role === TownPeople.LOADER) {
				TownPeople.load(person, vehicles[TownVehicles.VAN]);
			}

			const gesture = TownPeople.GESTURES[role];
			const frame = (gesture === undefined) ? null : TownPeople.getFrame(gesture);

			// Les pousseurs n'ont lieu d'être que si l'un d'eux va au champ : ils sont alors tous les quatre là. Les
			// équipiers ne cueillent qu'au champ dessiné, qui n'est là que sans plan
			if(gesture?.hauls && hauls.every(trips => trips.length === 0)) {
				continue;
			}

			if(gesture?.picks !== undefined && (harvest === null || harvest.picking === null)) {
				continue;
			}

			if(frame !== null) {

				// Le chemin d'un pousseur change de semaine en semaine : chacune de ses traites porte le sien (`loop()`), et le
				// sien est celui de son premier aller, aucun s'il n'en a pas
				if(gesture.hauls) {
					person.path = (hauled[role].length > 0) ? hauled[role][0].path : null;
				} else {
					person.path = TownMotion.getPath([at, ...(gesture.via ?? []).map(point => TownPeople.getPoint(frame, point)), TownPeople.getPoint(frame, gesture.to)], TownPeople.BEND);
				}

				person.gaze = (gesture.gaze === undefined) ? null : TownPeople.getPoint(frame, gesture.gaze);
				person.phase = gesture.phase;
				person.carries = gesture.carries ?? null;
				person.stray = gesture.stray ?? Infinity;

				if(gesture.hauls) {
					person.trips = hauled[role];
				} else if(gesture.presides) {

					if(isMoving) {
						const bench = TownDecor.SPOTS.banc;
						Object.assign(person, TownPeople.preside(person.path, TownDecor.getSpot(bench, drawnField), bench.scale, months, monthLength));
					}

				} else if(gesture.picks !== undefined) {

					if(isMoving) {
						Object.assign(person, TownPeople.pick(gesture.picks, person.path.length, harvest.picking, monthLength));
					}

				} else if(gesture.follows !== undefined) {

					const followed = vehicles[gesture.follows];
					person.trips = TownPeople.follow(followed.trips.filter(trip => TownVehicles.isReversing(trip) === false), person.path.length);

					// L'au revoir se fait au bout des pas, tourné vers le véhicule qui repart, comme le producteur de la maquette
					// vers le fourgon (POC annee.js:156)
					const heading = TownPeople.getHeading(gesture.to, TownVehicles.getStop(followed));
					person.stops = followed.trips.filter(trip => TownVehicles.isReturn(trip)).map(({ start }) => [start, start + TownPeople.FAREWELL, 'stand', heading]);

				}

				TownPeople.prepareTrips(person);

			}

			// `getManner()` lit le dernier geste commencé : la liste reste dans l'ordre de leurs débuts
			if(isMoving) {
				person.moves = [...person.moves, ...TownPeople.getCheers(role, person, vehicles, occasions, monthLength)].sort(([first], [second]) => first - second);
			}

			people[role] = person;

		}

		const market = TownPeople.getMarket(anchors);

		// La réserve se pose avec le marché, qu'il y prenne ou qu'il reste à son poste
		if(market !== null && people[TownPeople.SELLER_SECOND] !== undefined) {
			people[TownPeople.SELLER_SECOND].reserve = TownPeople.getReserve(market);
		}

		// Le second vendeur se poste au même lieu que le premier : il tient le marché avec lui, apport ou non
		if(isMoving && market !== null && people[TownPeople.SELLER] !== undefined) {
			const sales = TownPeople.trade(people, market, sold, months, monthLength);
			TownPeople.unload(people[TownPeople.SELLER_SECOND], market, harvest, sales, monthLength);
		}

		// La fête tient à la table que le décor ne pose qu'avec un plan (`TownDecor.getSpots()`)
		if(drawnField === false) {

			Object.keys(TownPeople.PARTY).slice(0, team.length).forEach((role, guest) => {

				const feast = TownPeople.feast(role, anchors, months * monthLength, isMoving);

				if(feast !== null) {
					people[role] = Object.assign(TownPeople.getPerson(TownPeople.GUESTS[guest % TownPeople.GUESTS.length], feast.at, feast.facing, isMoving), feast, { guest });
				}

			});

		}

		// Les pousseurs prennent d'abord les membres de l'équipe que la table montre sur leur avatar, dans l'ordre de leurs
		// places, chacun sa brouette ; ceux qui restent gardent leur silhouette (décidé le 2026-11-01). Un convive anonyme
		// n'est personne : sa silhouette au champ ne dirait rien de plus. Un même membre paraît ainsi deux fois, à plus de
		// 40 m de lui-même, le champ réel commençant à l'ouest de `TownField.EAST` (`People::testPushersAreTheTeamFirst()`)
		const members = Object.values(people).filter(({ guest }) => guest !== null && team[guest] !== null).map(({ guest }) => guest);

		TownPeople.PUSHERS.filter(role => people[role] !== undefined).forEach((role, index) => {
			people[role].member = members[index] ?? null;
		});

		return people;

	}

	/**
	 * Une personne à son poste, `at`, tournée vers `facing`, sans rien d'autre à faire : ce que `plan()` lui ajoute ensuite.
	 * `guest` est son rang dans l'équipe attablée, null hors de la fête, et `member` celui du convive dont un pousseur prend
	 * l'avatar, null pour qui garde sa silhouette.
	 */
	static getPerson(slug, at, facing, lively) {
		return { slug, at, facing, path: null, trips: [], gaze: null, phase: 0, carries: null, side: 1, stray: Infinity, watches: [], moves: [], crouches: [], bare: [], backward: [], away: [], held: [], stops: [], hauls: [], outings: [], laden: [], seat: 0, aside: null, passes: [], lively, guest: null, member: null, reserve: null };
	}

	/**
	 * Les saluts et les sauts de joie d'un rôle, `[début, 'salute', durée]` ou `[début, 'joy']`. Celui qui reçoit les prend
	 * du camion : il salue le camion qui arrive sur la place, saute au bout des pas qu'il fait ensuite, et salue d'un au
	 * revoir le camion qui en repart. Le magasinier saute au milieu du mois d'une paie, ou à son retour au poste s'il est
	 * alors parti porter la palette (`carry()`) ; les associés saluent puis sautent au milieu du mois d'un apport.
	 */
	static getCheers(role, person, vehicles, { pay, contribution }, monthLength) {

		const middle = month => (month + TownPeople.JOY_AT) * monthLength;

		if(role === TownPeople.GREETER && vehicles[TownPeople.TRUCK] !== undefined) {
			return [
				...vehicles[TownPeople.TRUCK].trips.filter(trip => TownVehicles.isDeparture(trip)).map(({ start, duration }) => [start + duration, 'salute', TownPeople.SALUTE]),
				...vehicles[TownPeople.TRUCK].trips.filter(trip => TownVehicles.isReturn(trip)).map(({ start }) => [start, 'salute', TownPeople.FAREWELL]),
				...person.trips.filter(trip => trip.to > 0).map(({ start, duration }) => [start + duration, 'joy'])
			];
		}

		if(role === TownPeople.TENDER) {
			return pay.map(month => {
				const haul = person.hauls.find(({ leave, back }) => leave <= middle(month) && back > middle(month));
				return [(haul === undefined) ? middle(month) : haul.back, 'joy'];
			});
		}

		if(TownPeople.PARTNERS.includes(role)) {
			return contribution.flatMap(month => [[middle(month), 'salute', TownPeople.SALUTE], [middle(month) + TownPeople.SALUTE, 'joy']]);
		}

		return [];

	}

	/**
	 * La réserve du second vendeur au marché `market` (`getMarket()`) : `at`, le milieu du pied de sa pile, `[x, z]` en
	 * mètres du plateau, et `heading`, le cap qu'il y prend, de son poste vers elle.
	 */
	static getReserve({ second, reserve }) {

		const heading = TownPeople.getHeading(second, reserve);

		return { at: [reserve[0] + Math.sin(heading) * TownPeople.RESERVE_REACH, reserve[1] + Math.cos(heading) * TownPeople.RESERVE_REACH], heading };

	}

	// L'angle d'un personnage, dont l'avant regarde vers le sud au repos, tourné de `[x, z]` vers `[towardX, towardZ]`
	static getHeading([x, z], [towardX, towardZ]) {
		return Math.atan2(towardX - x, towardZ - z);
	}

	// Le cap de qui marche sur `path` au cap `yaw` du trajet, vers sa fin quand `way` est positif
	static getWalking(yaw, way) {
		return Math.atan2(Math.cos(yaw) * way, -Math.sin(yaw) * way);
	}

	/**
	 * L'arc d'une traite qui part dans une autre direction que le cap de la personne, ou null (`getRoute()`) : le plus
	 * large, jusqu'à `ARC` et à l'écart au trajet que la personne s'accorde, dont le rejoint ne tourne nulle part plus
	 * serré que lui.
	 */
	static getArc(person, { path, start, from, to }) {

		const way = Math.sign(to - from);
		const length = Math.abs(to - from);
		const [x, z, yaw] = path.at(from);
		const heading = TownPeople.getStep(person, start - .001).heading;

		let turn = Math.atan2(Math.sin(TownPeople.getWalking(yaw, way) - heading), Math.cos(TownPeople.getWalking(yaw, way) - heading));

		if(Math.abs(turn) < TownPeople.BEND_GATE) {
			return null;
		}

		// Un demi-tour exact n'a pas de plus court côté : l'arrondi en choisirait un au hasard du calcul
		if(Math.PI - Math.abs(turn) < 1e-6) {
			turn = Math.PI * person.side;
		}

		const base = { path, from, way, length, x, z, heading, turn };
		const fits = arc => (arc.bend * arc.radius <= 1);

		// Un arc de rayon r qui tourne de φ s'écarte du trajet de r × (1 - cos φ). Qui ne s'accorde pas d'arc assez large
		// tourne sur place, sans qu'on le cherche
		const widest = Math.min(TownPeople.ARC, person.stray / (1 - Math.cos(turn)));

		if(widest < TownPeople.ARC_LEAST) {
			return null;
		}

		let arc = TownPeople.getRoute(base, widest);

		// Le rejoint se serre quand l'arc s'élargit : on cherche le rayon par dichotomie, au centimètre près
		if(fits(arc) === false) {

			let [low, high] = [0, widest];

			while(high - low > .01) {

				const middle = (low + high) / 2;

				if(fits(TownPeople.getRoute(base, middle))) {
					low = middle;
				} else {
					high = middle;
				}

			}

			arc = TownPeople.getRoute(base, low);

		}

		return (arc.radius < TownPeople.ARC_LEAST) ? null : arc;

	}

	/**
	 * Le chemin de qui tourne sur un arc de rayon `radius` au départ d'une traite, puis rejoint son trajet : `sweep`, la
	 * longueur de l'arc, `shift`, l'écart au trajet au bout de l'arc, mesuré au point du trajet le plus proche, à `onto`
	 * mètres du départ, `rejoin`, la distance du trajet sur laquelle il s'efface, `lengths`, la longueur faite à chaque
	 * point de ce rejoint, `bend`, sa plus forte courbure ajoutée à celle du trajet, et `walked`, la longueur de tout le chemin jusqu'au bout de la
	 * traite, `length`.
	 */
	static getRoute({ path, from, way, length, x, z, heading, turn }, radius) {

		const sweep = radius * Math.abs(turn);
		const [endX, endZ] = TownPeople.getArcPoint({ x, z, heading, turn, radius }, 1);

		let onto = 0;

		for(let distance = 0; distance <= length / 2; distance += TownPeople.SAMPLE) {

			const [pathX, pathZ] = path.at(from + way * distance);
			const [ontoX, ontoZ] = path.at(from + way * onto);

			if(Math.hypot(pathX - endX, pathZ - endZ) < Math.hypot(ontoX - endX, ontoZ - endZ)) {
				onto = distance;
			}

		}

		const [ontoX, ontoZ] = path.at(from + way * onto);
		const arc = { x, z, heading, turn, radius, sweep, onto, rejoin: Math.min(TownPeople.REJOIN, (length - onto) / 2), shift: [endX - ontoX, endZ - ontoZ], length };

		const points = Math.max(TownPeople.SAMPLES, Math.ceil(arc.rejoin / TownPeople.SAMPLE));

		const distances = Array.from({ length: points + 1 }, (_, point) => onto + arc.rejoin * point / points);
		const rejoined = distances.map(distance => TownPeople.getRejoined(path, from, way, arc, distance));
		const followed = distances.map(distance => path.at(from + way * distance));
		const getTurn = (points, point) => {
			const [[earlierX, earlierZ], [beforeX, beforeZ], [afterX, afterZ]] = points.slice(point - 2, point + 1);
			const turned = Math.atan2(afterX - beforeX, afterZ - beforeZ) - Math.atan2(beforeX - earlierX, beforeZ - earlierZ);
			return Math.atan2(Math.sin(turned), Math.cos(turned));
		};

		arc.lengths = [0];
		arc.bend = 0;

		for(let point = 1; point <= points; point++) {

			const [[beforeX, beforeZ], [afterX, afterZ]] = [rejoined[point - 1], rejoined[point]];

			arc.lengths.push(arc.lengths.at(-1) + Math.hypot(afterX - beforeX, afterZ - beforeZ));

			// Le trajet a ses propres coins : seul compte ce que le rejoint y ajoute
			if(point > 1) {
				arc.bend = Math.max(arc.bend, Math.abs(getTurn(rejoined, point) - getTurn(followed, point)) / Math.hypot(afterX - beforeX, afterZ - beforeZ));
			}

		}

		arc.walked = sweep + arc.lengths.at(-1) + length - onto - arc.rejoin;

		return arc;

	}

	// Le point du rejoint à `distance` mètres du départ de la traite, sur le trajet : l'écart au bout de l'arc s'y efface en
	// douceur, sans que le cap saute à ses deux bouts
	static getRejoined(path, from, way, { shift, onto, rejoin }, distance) {

		const [x, z] = path.at(from + way * distance);
		const left = 1 - TownMotion.ease((distance - onto) / rejoin, TownMotion.RAMP);

		return [x + shift[0] * left, z + shift[1] * left];

	}

	// Le point de l'arc fait à la part `share` de sa longueur
	static getArcPoint({ x, z, heading, turn, radius }, share) {

		const side = Math.sign(turn);
		const angle = heading + turn * share;

		return [
			x + radius * side * (Math.cos(heading) - Math.cos(angle)),
			z + radius * side * (Math.sin(angle) - Math.sin(heading))
		];

	}

	/**
	 * Où est sur son chemin, `[x, z, cap]`, celui qui a fait `walked` mètres d'une traite qui part sur un arc : sur l'arc,
	 * son cap tourne avec lui ; sur le rejoint, il suit la pente de ce qui reste ; ensuite, il est sur le trajet.
	 */
	static getBent(path, { from, to, arc }, walked) {

		if(walked < arc.sweep) {
			return [...TownPeople.getArcPoint(arc, walked / arc.sweep), arc.heading + arc.turn * walked / arc.sweep];
		}

		const way = Math.sign(to - from);
		const along = walked - arc.sweep;
		const { lengths } = arc;

		if(along >= lengths.at(-1)) {
			const [x, z, yaw] = path.at(from + way * (arc.onto + arc.rejoin + along - lengths.at(-1)));
			return [x, z, TownPeople.getWalking(yaw, way)];
		}

		const point = lengths.findIndex(length => length > along);
		const share = (point - 1 + (along - lengths[point - 1]) / (lengths[point] - lengths[point - 1])) / (lengths.length - 1);
		const distance = arc.onto + arc.rejoin * share;

		const [x, z] = TownPeople.getRejoined(path, from, way, arc, distance);
		const [aheadX, aheadZ] = TownPeople.getRejoined(path, from, way, arc, distance + .08);

		return [x, z, Math.atan2(aheadX - x, aheadZ - z)];

	}

	/**
	 * Où se tient une personne à un instant et ce qu'elle y fait : `{ x, z, heading, pose, phase, carry }`, `carry` à vrai
	 * quand elle porte une caisse, puis ses gestes au poste (`getManner()`). Son cap ne saute pas : à l'arrivée d'une
	 * traite comme au départ de celle qui n'a pas d'arc, elle se tourne en `TURN` secondes, en `LADEN_TURN` cagette en
	 * mains, du cap qu'elle avait vers celui qu'elle prend, par le plus court des deux sens. Les pièces se lisent à `rolled` :
	 * au-delà de x1, elles suivent l'horloge du quai (`TownCoins.update()`), et elle s'écarte de celles qui sont dessinées.
	 */
	static placeAt(person, time, rolled = time) {

		const step = TownPeople.getStep(person, time);
		const [asideX, asideZ] = TownPeople.getYield(person, step, rolled);
		const placed = { ...step, x: step.x + asideX, z: step.z + asideZ };

		let turned = null;

		// Une sortie comme une attente regardée ou un arrêt fait tourner deux fois : à son début et à sa fin. Une traite qui
		// part sur un arc tourne en marchant, et son début ne compte pas
		const spans = [
			...person.trips.map(({ start, duration, arc }) => [start, start + duration, arc !== null]),
			...person.watches.map(([from, to]) => [from, to, false]),
			...person.stops.map(([from, to]) => [from, to, false])
		];

		for(const [from, to, bends] of spans) {

			if(from <= time && (to <= time || bends === false)) {
				turned = Math.max(turned ?? -Infinity, (to > time) ? from : to);
			}

		}

		const fade = TownPeople.getFade(person, time, placed.pose);

		const isLaden = person.laden.some(([from, to]) => turned >= from && turned < to);
		const span = isLaden ? TownPeople.LADEN_TURN : TownPeople.TURN;

		if(turned === null || time - turned >= span) {
			return { ...placed, ...TownPeople.getManner(person, time, placed), fade };
		}

		// Le cap d'avant se lit une milliseconde plus tôt : l'arrivée d'une traite et le départ de la suivante, au même
		// instant à l'arrondi près, ne font ainsi qu'un seul demi-tour. Cagette en mains, il se lit tel qu'il est montré : un
		// changement de cap qui en interrompt un autre partirait sinon d'un cap que le corps n'a pas atteint
		const from = isLaden ? TownPeople.placeAt(person, turned - .001).heading : TownPeople.getStep(person, turned - .001).heading;
		const turn = Math.atan2(Math.sin(placed.heading - from), Math.cos(placed.heading - from));
		const turning = { ...placed, heading: from + turn * TownMotion.ease((time - turned) / span, TownMotion.RAMP) };

		return { ...turning, ...TownPeople.getManner(person, time, turning), fade };

	}

	/**
	 * Où se tient `[x, z]` devant le trajet `path` : `[distance du départ où il en passe au plus près, au quart de mètre,
	 * écart en travers, signé, cap du trajet à ce point]`. Les points du trajet se prennent une fois (`routePoints`).
	 */
	static getAcross(path, [x, z]) {

		if(TownPeople.routePoints.has(path) === false) {
			TownPeople.routePoints.set(path, Array.from({ length: Math.floor(path.length * 4) + 1 }, (_, step) => path.at(step / 4)));
		}

		const points = TownPeople.routePoints.get(path);

		let [near, nearest] = [0, Infinity];

		points.forEach(([pointX, pointZ], index) => {

			const distance = Math.hypot(x - pointX, z - pointZ);

			if(distance < nearest) {
				[near, nearest] = [index, distance];
			}

		});

		const [nearX, nearZ, yaw] = points[near];

		return [near / 4, (z - nearZ) * Math.cos(yaw) + (x - nearX) * Math.sin(yaw), yaw];

	}

	/**
	 * Le pas de côté, `[x, z]` en mètres du plateau, de qui se tient en `x`, `z` devant les pièces de `passes`
	 * (`TownScene.draw()`) lues à l'instant `time` : à `YIELD` mètres en travers de la route quand la pièce ou sa trainée est à sa hauteur,
	 * puis de moins en moins jusqu'à rien à `YIELD_AHEAD` mètres de plus, du côté où est son poste `at`. Le plus grand, quand
	 * deux pièces se suivent.
	 */
	static getYield({ at, passes }, { x, z }, time) {

		const trail = TownCoins.TRAIL.at(-1)[0];
		const late = (TownPeople.YIELD + TownPeople.YIELD_AHEAD + trail) / TownScene.COIN_SPEED;

		// Où il se tient devant chaque route, lu une fois quel que soit le nombre de pièces qui y roulent
		const places = new Map();

		let aside = [0, 0];

		for(const { start, entering, route: { path, roll, duration } } of passes) {

			if(start > time + late) {
				break;
			}

			if(time > start + duration + late) {
				continue;
			}

			if(places.has(path) === false) {
				places.set(path, [...TownPeople.getAcross(path, [x, z]), Math.sign(TownPeople.getAcross(path, at)[1]) || 1]);
			}

			const [near, across, yaw, side] = places.get(path);

			// Où elle roule comme `TownCoins.update()` la pose, et à la même allure avant et après sa route : il s'écarte avant
			// qu'elle saute de sa pile, et revient après qu'elle y est arrivée
			const rolled = (time - start - (entering ? TownCoins.HOP : duration - TownCoins.HOP - roll)) / roll;
			const ahead = (near - TownCoins.HOP_REACH - (path.length - TownCoins.HOP_REACH) * (entering ? rolled : 1 - rolled)) * (entering ? 1 : -1);
			const reach = TownPeople.YIELD * (1 - MapScene.smooth(TownPeople.YIELD, TownPeople.YIELD + TownPeople.YIELD_AHEAD, Math.max(0, ahead, -ahead - trail)));

			// Du côté de son poste : un marcheur dont l'arc frôle l'axe ne saute pas d'un bord à l'autre. Le pas s'efface avec la
			// portée, entier à la hauteur de la pièce et nul hors de portée, de quelque côté de l'axe qu'il soit
			const push = side * Math.max(0, reach - side * across) * reach / TownPeople.YIELD;

			if(Math.abs(push) > Math.hypot(...aside)) {
				aside = [Math.sin(yaw) * push, Math.cos(yaw) * push];
			}

		}

		return aside;

	}

	/**
	 * La pose que quitte une personne depuis moins de `FADE` secondes, `{ pose, phase, carry, share }`, `share` allant de 0
	 * au changement à 1 au bout du passage, ou null. Elle change de pose au départ et à la fin de chaque traite et au début
	 * de chaque arrêt, et se lit de cet instant, sans rien garder d'une image à l'autre : un mois choisi rend la même image
	 * que la lecture qui y passe.
	 */
	static getFade(person, time, pose) {

		if(person.lively === false) {
			return null;
		}

		const edges = [...person.trips.flatMap(({ start, duration }) => [start, start + duration]), ...person.crouches.map(([start]) => start), ...person.stops.map(([start]) => start)].filter(at => at <= time && time - at < TownPeople.FADE);

		if(edges.length === 0) {
			return null;
		}

		const edge = Math.max(...edges);

		// Debout, la caisse se tient par les gestes du poste (`getManner()`) : le client part avec celle qu'il vient de prendre
		const step = TownPeople.getStep(person, edge - .001);
		const { pose: left, phase } = step;
		const carry = (left === 'stand') ? TownPeople.getManner(person, edge - .001, step).carry : step.carry;

		return (left === pose) ? null : { pose: left, phase, carry, share: (time - edge) / TownPeople.FADE };

	}

	/**
	 * Les gestes de qui se tient debout : `kneel`, de 0 à `KNEEL`, le demi-accroupi de qui pose ou prend une caisse,
	 * `salute`, de 0 à 1, le bras levé, `raise`, son angle, la main qui s'agite, `jump`, de 0 à 1, la hauteur du saut,
	 * `cheer`, de 0 à 1, les bras levés de joie, `carry`, la caisse qu'il tient, `mood`, l'émotion de son visage, ou null
	 * pour celui du repos, et `waiting`, de 0 à 1, la part de l'attente que ces gestes lui laissent (`updateIdle()`). Tous nuls en marche et sous `prefers-reduced-motion`, l'attente entière. Le
	 * saut et la main du salut se déphasent par la place du poste (`beat`).
	 */
	static getManner({ at, moves, lively }, time, { pose, carry }) {

		if(lively === false || pose !== 'stand') {
			return { kneel: 0, salute: 0, jump: 0, cheer: 0, tend: 0, point: 0, bow: 0, partner: null, carry, mood: null, waiting: 1 };
		}

		const beat = at[0] * .37 + at[1] * .61;
		const move = moves.findLast(([start]) => start <= time);
		const [kind, age, length, partner] = (move === undefined) ? [null, Infinity, 0, null] : [move[1], time - move[0], move[2], move[3] ?? null];

		let kneel = 0;
		let salute = 0;
		let cheer = 0;
		let jump = 0;
		let tend = 0;
		let point = 0;
		let bow = 0;
		let isCarrying = carry;

		if(kind === 'salute') {
			salute = TownAnimals.bump(age, length, .3, .3);
		} else if(kind === 'joy') {
			cheer = TownAnimals.bump(age, TownPeople.JOY, .2, .2);
			jump = cheer * Math.abs(Math.sin(time * TownPeople.HOP + beat));
		} else if((kind === 'stow' || kind === 'take') && age < length) {

			// La caisse passe du sol aux mains, ou des mains au sol, au plus bas du geste
			kneel = TownPeople.KNEEL * Math.sin(age * Math.PI / length);
			isCarrying = (kind === 'stow') ? (age < length / 2) : (age >= length / 2);

		} else if(kind === 'take') {

			// Entre la prise et la pose qui la suit, le temps qu'il se tourne, la caisse reste dans ses mains
			isCarrying = true;

		} else if((kind === 'tend' || kind === 'receive') && age < length) {

			// La cagette passe des mains du vendeur à celles de l'acheteur au plus fort du geste, bras tendus des deux côtés
			tend = Math.sin(age * Math.PI / length);
			isCarrying = (kind === 'tend') ? (age < length / 2) : (age >= length / 2);

		} else if(kind === 'choose' && age < length) {
			point = TownAnimals.bump(age, length, .3, .3);
		} else if(kind === 'pay' && age < length) {
			bow = Math.sin(age * Math.PI / length);
		}

		// Penché sur ce qu'il fait, saluant ou sautant, il n'attend plus : il ne regarde plus ailleurs, et ne respire plus
		// comme celui qui attend
		const waiting = 1 - Math.max(kneel / TownPeople.KNEEL, salute, cheer, tend, point, bow);

		return {
			kneel,
			salute,
			raise: salute * (TownPeople.RAISE[0] + TownPeople.RAISE[1] * Math.sin(time * 9 + beat)),
			jump,
			cheer,
			tend,
			point,
			bow,
			partner: (tend > 0 || ((kind === 'take') && isCarrying)) ? partner : null,
			carry: isCarrying,
			mood: null,
			waiting
		};

	}

	/**
	 * Le pas d'une personne à un instant, son cap pris d'un coup : à son poste tant qu'elle n'est pas sortie et dès qu'elle
	 * est rentrée, en marche pendant une traite, sur l'arc puis le rejoint qui la mettent en route, arrêtée au bout entre
	 * deux. Arrêtée, elle prend la pose et le cap de l'arrêt en cours (`stops`), s'il y en a un.
	 */
	static getStep({ at, facing, path, trips, gaze, phase, carries, watches, crouches, bare, backward, stops }, time) {

		let trip = null;

		for(const candidate of trips) {

			if(candidate.start > time) {
				break;
			}

			trip = candidate;

		}

		const isWalking = (trip !== null && time < trip.start + trip.duration);
		const stop = isWalking ? undefined : stops.find(([from, to]) => time >= from && time < to);
		const halt = placed => (stop === undefined) ? placed : { ...placed, heading: stop[3], pose: stop[2] };

		if(trip === null || (isWalking === false && trip.to === 0 && (trip.path === path || trip.home))) {
			const watched = watches.find(([from, to]) => time >= from && time < to);
			const isCrouching = crouches.some(([from, to]) => time >= from && time < to);
			return halt({ x: at[0], z: at[1], heading: TownPeople.getHeading(at, (watched === undefined) ? facing : watched[2]), pose: isCrouching ? 'crouch' : 'stand', phase, carry: false });
		}

		const distance = TownMotion.placeAt(trips, time);

		// Au bout de l'aller, celui qui rapporte une caisse la tient déjà
		if(isWalking === false) {
			const [x, z] = trip.path.at(distance);
			return halt({ x, z, heading: TownPeople.getHeading([x, z], gaze ?? at), pose: 'stand', phase, carry: (carries === 'back') || (carries === 'bought' && trip.from > 0) });
		}

		const way = Math.sign(trip.to - trip.from);
		const [x, z, yaw] = trip.path.at(distance);

		// Qui part sur un arc fait plus de chemin que le trajet, au prorata du temps de la traite
		const done = Math.abs(distance - trip.from);
		const walked = (trip.arc === null) ? done : done * trip.arc.walked / trip.arc.length;

		// Une personne revient en marchant face à son poste, là où un véhicule recule : seul celui qui ramène sa brouette
		// recule (`getLoading()`)
		const looking = backward.some(([from, to]) => time >= from && time < to) ? -way : way;
		const [bentX, bentZ, heading] = (trip.arc === null) ?
			[x, z, TownPeople.getWalking(yaw, looking)] :
			TownPeople.getBent(trip.path, trip, walked);

		return {
			x: bentX,
			z: bentZ,
			heading,
			pose: 'walk',
			phase: phase + (distance + trip.slip + way * (walked - done)) * TownPeople.STRIDE,
			carry: (carries === 'both' || ((way > 0) ? (carries === 'out') : (carries === 'back' || carries === 'bought'))) && bare.some(([from, to]) => time >= from && time < to) === false
		};

	}

	/**
	 * `earth` est la terre du bourg (`TownRoads.getEarth()`, `TownPlaces.getEarth()`), où se pose qui s'y tient, les autres
	 * sur l'herbe. `moving` dit si le vendeur jongle quand on le clique (faux sous `prefers-reduced-motion`).
	 */
	constructor(THREE, ramp, people, earth, moving = true) {

		this.played = TownPlayed.ALIGNED;

		this.THREE = THREE;
		this.ramp = ramp;
		this.people = people;
		this.earth = earth;
		this.moving = moving;

		// Le jonglage : l'instant où il a commencé, en secondes de l'horloge de la page, s'il vient d'être armé, s'il se jouait à
		// la dernière image, et les balles, montées avec le vendeur
		this.juggled = -Infinity;
		this.armed = false;
		this.juggling = false;
		this.balls = [];
		this.ballMaterials = [];

		// Le salut de la présidente, de la même façon
		this.waved = -Infinity;
		this.waveArmed = false;

		// Le cahot d'une brouette poussée, de la même façon : le rôle de qui la pousse, armé par le clic puis tenu tant qu'il dure
		this.jolted = -Infinity;
		this.joltArmed = null;
		this.jolting = null;

		// Les rôles des convives qui restent à attabler sur leur avatar (`seat()`), que la photo de l'équipe attend
		this.seating = [];

		this.root = new THREE.Group();

		// Un personnage se peint par sommet (`sceneCreateFigure()`) : une seule matière pour tous, à part de celles du bourg,
		// qui portent chacune une couleur
		this.material = null;
		this.figure = null;

		// Par rôle, le personnage monté et ce qu'il montrait à la dernière image
		this.figures = {};

		// L'équipe attablée, telle que `SceneCrew.prepare()` la rend, que `dispose()` ferme
		this.avatars = null;

		// Par rôle, les gestes de l'attente sur un tour de `GESTURE_CYCLE` secondes (`getGestures()`), tirés au montage
		this.gestures = {};

		// La photo de l'équipe que prend `TownPhoto` : `places`, par rôle, la place de chacun sur la photo (`photo()`), et
		// `share`, la part faite du chemin qui l'y mène. Null hors de la photo
		this.posing = null;

	}

	/**
	 * Monte chaque personne depuis `pair`, la paire commune, ou `town`, celle du bourg, pour les rôles de `TOWNSFOLK`, par
	 * `figure`, la fabrique des personnages du socle. Une silhouette qui manque à sa paire laisse son poste vide. Un convive
	 * de la fête dont l'équipe a l'avatar, dans `avatars` (`SceneCrew.prepare()`, null pour une équipe anonyme), s'attable
	 * ensuite sur son avatar (`seat()`), puis le pousseur qui prend le même membre (`member`) vient sur le même avatar.
	 */
	mount(figure, pair, town, avatars = null) {

		this.figure = figure;
		this.material = new this.THREE.MeshToonMaterial({ vertexColors: true, gradientMap: this.ramp });
		this.avatars = avatars;
		this.gestures = TownPeople.getGestures(this.people, figure.gestures.length);

		const waiting = [];

		for(const [role, { slug, guest, member }] of Object.entries(this.people)) {

			const source = TownPeople.TOWNSFOLK.includes(role) ? town : pair;
			const rank = guest ?? member;
			const avatar = (rank === null || avatars === null) ? null : avatars.team[rank];

			if(avatar !== null) {
				waiting.push([role, avatar]);
			} else if(Object.hasOwn(source.index.models, slug)) {
				this.place(role, figure.assemble(source, slug, this.material, { tool: true }), pair);
			}

		}

		// La table d'abord, que la photo attend, puis le champ
		this.seat(pair, [...waiting.filter(([role]) => Object.hasOwn(TownPeople.PARTY, role)), ...waiting.filter(([role]) => Object.hasOwn(TownPeople.PARTY, role) === false)]);

		// La présidente a sa fiche, que son clic ouvre en même temps que son salut (`TownScene.touch()`)
		const waver = this.figures[TownPeople.WAVER];

		if(waver !== undefined) {
			waver.body.root.userData.place = TownScene.PRESIDENT;
		}

		const juggler = this.figures[TownPeople.JUGGLER];

		if(juggler !== undefined) {

			juggler.body.root.userData.place = TownPeople.JUGGLER_PLACE;
			juggler.body.root.userData.gesture = () => this.juggle();

			this.ballMaterials = TownPeople.BALLS.map(color => new this.THREE.MeshToonMaterial({ color, gradientMap: this.ramp }));
			this.balls = this.ballMaterials.map(material => {

				const ball = new this.THREE.Mesh(new this.THREE.IcosahedronGeometry(TownPeople.CASCADE.ball * TownPeople.SCALE, 0), material);
				ball.castShadow = true;
				ball.visible = false;

				this.root.add(ball);

				return ball;

			});

		}

	}

	/**
	 * Pose le corps `body` monté pour `role` dans le bourg, avec ce qu'il tient, et la pile de sa réserve pour le second
	 * vendeur (`shelve()`) : sans corps monté, pas de pile.
	 */
	place(role, body, pair) {

		// Deux silhouettes tiennent une houe ou une fourche, fondue dans leur bras : montée à part, elle se retire, et le
		// bras reprend le balancier d'une main vide, que pose() réduit pour qui porte un outil
		if(body.tool !== null) {
			body.bones.brasG.remove(body.tool.mesh);
			body.tool.mesh.geometry.dispose();
			body.tool = null;
		}

		// Chaque pousseur tient sa brouette comme un paysan de l'équipe du plan 3D (`SceneCrew.wheel()`), et celui qui charge
		// la sienne
		const isWheeling = (TownPeople.PUSHERS.includes(role) || role === TownPeople.LOADER);
		const { barrow, push } = isWheeling ? SceneCrew.wheel(this.THREE, this.figure, pair, body, this.material) : { barrow: null, push: null };

		body.root.scale.setScalar(TownPeople.SCALE);
		body.root.traverse(object => {
			if(object.isMesh) {
				object.castShadow = true;
			}
		});

		// Le cahot se pose sur la brouette telle que `SceneCrew.tilt()` l'a laissée, que `rest` garde
		if(TownPeople.PUSHERS.includes(role)) {
			barrow.userData.gesture = () => this.jolt(role);
		}

		const held = this.canCarry(role, pair) ? this.hold(role, body, pair) : null;
		const load = ([TownPeople.LOADER, TownPeople.SELLER_SECOND].includes(role) && held !== null) ? this.stack(role, held, pair) : null;

		if(this.people[role].reserve !== null && Object.hasOwn(pair.index.models, 'caisse')) {
			this.shelve(this.people[role].reserve, pair);
		}

		this.root.add(body.root);
		this.figures[role] = { body, shown: null, held, load, isHolding: false, isFree: true, barrow, rest: null, push, feeling: null, emotion: null, still: null, idlePhase: TownPeople.getRandom(role)() * 2 * Math.PI };

	}

	/**
	 * Monte un à un, chacun dans sa tâche, chaque convive et chaque pousseur de `waiting` sur son avatar, jusqu'à ce que la
	 * scène soit fermée, comme l'équipe du plan 3D construit ses modèles (`SceneCrew.buildModels()`) : un avatar coûte
	 * plusieurs images à construire, et toute l'équipe montée d'un coup retarderait d'autant la première où paraissent les
	 * gens. Sa place reste vide d'ici là, plutôt qu'occupée par une silhouette qui changerait de corps sous les yeux.
	 * `seating` ne retient que les convives : la photo du 31 décembre ne montre que la table, et n'a pas à attendre le champ.
	 */
	seat(pair, waiting) {

		this.seating = waiting.map(([role]) => role).filter(role => Object.hasOwn(TownPeople.PARTY, role));

		if(waiting.length === 0) {
			return;
		}

		const avatars = this.avatars;

		const next = () => {

			if(avatars.closed) {
				return;
			}

			const [role, avatar] = waiting.shift();

			// Un avatar qui ne se monte pas lève ici, sans priver les suivants de leur tour
			try {

				const body = TownPeople.PUSHERS.includes(role) ? this.assemblePusher(avatars.loaded, avatar, role, pair) : this.assembleAvatar(avatars.loaded, avatar);

				if(body !== null) {
					this.place(role, body, pair);
				}

			} finally {
				this.seat(pair, waiting);
			}

		};

		// La boucle de rendu tient le fil sans répit, et une attente sans échéance n'y trouve jamais de temps libre. Sans
		// `requestIdleCallback`, un avatar par tâche laisse encore la page dessiner entre deux
		if(typeof requestIdleCallback === 'function') {
			requestIdleCallback(next, { timeout: TownPeople.SEATING });
		} else {
			setTimeout(next);
		}

	}

	/**
	 * Le corps de l'avatar `avatar`, une entrée de `team` de `SceneCrew.prepare()`, monté par `loaded` (`SceneLoader.loadAvatar()`)
	 * sur son modèle téléversé ou sa composition (`SceneCrew.buildModel()`). Un modèle téléversé vient d'un fichier que la
	 * scène n'a pas fait : s'il ne se monte pas ou ne prend pas les poses de la fête et de la photo, son auteur s'attable sous sa composition,
	 * comme dans l'équipe du plan 3D (`SceneCrew.mountActor()`). Une composition qui lève est un défaut du produit, qui remonte.
	 */
	assembleAvatar(loaded, avatar) {

		avatar.model ??= SceneCrew.buildModel(loaded, avatar);

		if(avatar.model.uploaded === true) {

			try {

				const body = loaded.figure.assemble(avatar.model, 'avatar', this.material);
				[...TownPeople.FEAST_POSES, ...TownPeople.PHOTO_POSES].forEach(name => this.pose({ body }, name, 0, { phase: 0, time: 0, carry: null }));

				return body;

			} catch(error) {
				console.error(error);
			}

			avatar.model = SceneCrew.compose(loaded, avatar.fiche);

		}

		return loaded.figure.assemble(avatar.model, 'avatar', this.material);

	}

	/**
	 * Le corps du pousseur `role` sur l'avatar `avatar`, le membre que la table montre aussi : son modèle est celui de la
	 * table (`assembleAvatar()`), construit une fois pour les deux. Une brouette se tient à bout de bras, et un modèle
	 * téléversé ancien peut avoir des bras qui ne tiennent pas un objet : il passe d'abord le jugement de portée que la
	 * conversion applique (`hold()` sur la caisse de l'équipe du plan 3D, `base/scene/test/UploadReach.t.php`). Refusé, le
	 * membre pousse sous sa composition, construite à part sans toucher au modèle de la table, et pour lui seul puisqu'un
	 * membre ne pousse qu'une brouette ; si elle lève aussi, la silhouette du rôle reprend la brouette, et son poste reste
	 * vide quand la paire commune ne la porte pas, comme dans `mount()`. L'échec reste à ce rôle, la scène ne tombe pas.
	 */
	assemblePusher(loaded, avatar, role, pair) {

		avatar.model ??= SceneCrew.buildModel(loaded, avatar);

		const models = [() => avatar.model];

		if(avatar.model.uploaded === true) {
			models.push(() => SceneCrew.compose(loaded, avatar.fiche));
		}

		for(const model of models) {

			try {

				const body = loaded.figure.assemble(model(), 'avatar', this.material);
				this.checkReach(body, pair);
				TownPeople.PUSHER_POSES.forEach(name => this.pose({ body }, name, 0, { phase: 0, time: 0, carry: null }));

				return body;

			} catch(error) {
				console.error(error);
			}

		}

		const slug = this.people[role].slug;

		return Object.hasOwn(pair.index.models, slug) ? this.figure.assemble(pair, slug, this.material, { tool: true }) : null;

	}

	/**
	 * Lève quand les bras de `body` ne tiennent pas la caisse de l'équipe du plan 3D contre la poitrine, à la longueur où
	 * elle la porte (`SceneCrew.CRATE_LONG`) : le jugement que la conversion d'un avatar téléversé refait sans three.
	 */
	checkReach(body, pair) {

		const crate = this.figure.prop(pair, 'caisse', this.material);

		try {
			crate.geometry.computeBoundingBox();
			crate.scale.setScalar(2 * SceneCrew.CRATE_LONG / crate.geometry.boundingBox.getSize(new this.THREE.Vector3()).x);
			this.figure.hold(body, crate);
		} finally {
			crate.geometry.dispose();
		}

	}

	/**
	 * Ce que le clic de la scène lit : le vendeur, une fois monté.
	 */
	getTargets() {
		return (this.figures[TownPeople.JUGGLER] === undefined) ? [] : [this.figures[TownPeople.JUGGLER].body.root];
	}

	/**
	 * Ce que le clic de la scène lit pour le cahot : les brouettes poussées, une fois montées. Le pousseur n'en est pas, ni
	 * la brouette de qui charge, dont le cahot ferait tomber la colonne de caisses.
	 */
	getBarrows() {
		return TownPeople.PUSHERS.filter(role => this.figures[role] !== undefined).map(role => this.figures[role].barrow);
	}

	/**
	 * Ce que le clic de la scène lit pour la fiche de la présidente et son salut : elle, une fois montée.
	 */
	getPresident() {
		return (this.figures[TownPeople.WAVER] === undefined) ? [] : [this.figures[TownPeople.WAVER].body.root];
	}

	/**
	 * Arme le salut de la présidente, que l'image suivante date. Sous `prefers-reduced-motion`, rien ne s'arme.
	 */
	wave() {

		if(this.moving) {
			this.waveArmed = true;
		}

	}

	/**
	 * Le salut à l'instant `now` de l'horloge de la page, en millisecondes, par-dessus ce que fait la présidente, en marche
	 * comme assise, celui de la maquette (`scenettes.js:96`) : le bras droit se lève, la main s'agite, et redescend. Un clic
	 * pendant qu'elle salue ne le relance pas. Tant qu'il dure, `update()` la repose à chaque image, sur quoi le bras se lève.
	 */
	updateWave(now) {

		const seconds = now / 1000;

		if(this.waveArmed && seconds - this.waved > TownPeople.WAVE) {
			this.waved = seconds;
		}

		this.waveArmed = false;

		const waver = this.figures[TownPeople.WAVER];

		if(waver === undefined) {
			return;
		}

		const age = seconds - this.waved;

		if(age < 0 || age > TownPeople.WAVE) {
			return;
		}

		waver.shown = null;

		const raised = TownAnimals.bump(age, TownPeople.WAVE, .3, .6);
		const arm = waver.body.arms[0];

		arm.rotation.x += (-.15 - arm.rotation.x) * raised;
		arm.rotation.z += (-2.45 - .4 * Math.sin(age * 9) - arm.rotation.z) * raised;

	}

	/**
	 * Arme le jonglage, que l'image suivante date. Sous `prefers-reduced-motion`, rien ne s'arme.
	 */
	juggle() {

		if(this.moving) {
			this.armed = true;
		}

	}

	/**
	 * Le jonglage à l'instant `now` de l'horloge de la page, en millisecondes, la cascade de la maquette (`scenettes.js:351`) :
	 * chaque balle passe d'une main à l'autre par un arc au-dessus de la tête, dans un sens puis dans l'autre, les trois à un
	 * tiers de lancer l'une de l'autre, et les bras se lèvent par-dessus la pose du poste. Balles et bras viennent et s'en vont
	 * ensemble, en grossissant puis en fondant. Un clic pendant qu'il jongle ne le relance pas. Il ne jongle qu'à son poste,
	 * les mains libres et sans geste en cours (`isFree`, posé par `update()`), et s'arrête dès qu'il le quitte : une caisse
	 * resterait dans son buste, sous les balles.
	 */
	updateJuggle(now) {

		const seconds = now / 1000;
		const juggler = this.figures[TownPeople.JUGGLER];
		const isFree = (juggler !== undefined && juggler.isHolding === false && juggler.isFree);

		if(this.armed && isFree && seconds - this.juggled > TownPeople.JUGGLE) {
			this.juggled = seconds;
		}

		this.armed = false;

		if(juggler === undefined) {
			return;
		}

		const age = seconds - this.juggled;
		const share = isFree ? TownAnimals.bump(age, TownPeople.JUGGLE, ...TownPeople.JUGGLE_FADE) : 0;

		this.balls.forEach(ball => ball.visible = (share > 0));

		if(share === 0) {

			if(this.juggling) {
				this.juggling = false;
				juggler.shown = null;
			}

			return;

		}

		this.juggling = true;

		const { root, arms } = juggler.body;
		const { pace, hands, height, arc, ahead } = TownPeople.CASCADE;

		// Les bras s'écrivent sur la pose de cette image : `update()` doit la reposer à la suivante, même immobile
		[1, -1].forEach((side, index) => {
			const { rotation } = arms[index];
			rotation.x += (-1.25 + .3 * Math.sin(seconds * Math.PI * 2 * pace + side) - rotation.x) * share;
			rotation.z += (side * .2 - rotation.z) * share;
		});

		juggler.shown = null;

		root.updateWorldMatrix(true, false);

		this.balls.forEach((ball, index) => {

			const throws = age * pace + index / 3;
			const flight = throws % 1;
			const side = (Math.floor(throws) % 2 === 1) ? -1 : 1;

			ball.position.set(side * (-hands + 2 * hands * flight), height + arc * flight * (1 - flight), ahead);
			root.localToWorld(ball.position);
			ball.scale.setScalar(share);

		});

	}

	/**
	 * Arme le cahot de la brouette que pousse `role`, que l'image suivante date. Sous `prefers-reduced-motion`, rien ne s'arme.
	 */
	jolt(role) {

		if(this.moving) {
			this.joltArmed = role;
		}

	}

	/**
	 * Le cahot à l'instant `now` de l'horloge de la page, en millisecondes, celui de la maquette (`scenettes.js:381`) : la
	 * brouette cliquée saute sur sa roue et roule d'un bord sur l'autre, autour de l'axe de la marche passant aux pieds de qui
	 * la pousse, de moins en moins, puis revient où `SceneCrew.tilt()` l'a posée. Lui ne bouge pas, et ses mains restent où
	 * elles étaient. Une seule brouette à la fois : un clic pendant un cahot ne le relance pas.
	 */
	updateJolt(now) {

		const seconds = now / 1000;
		const { length, roll, rollPace, hop, hopPace } = TownPeople.JOLT;

		if(this.joltArmed !== null && seconds - this.jolted > length) {
			this.jolted = seconds;
			this.jolting = this.joltArmed;
		}

		this.joltArmed = null;

		if(this.jolting === null) {
			return;
		}

		const { barrow, rest } = this.figures[this.jolting];
		const age = seconds - this.jolted;

		if(age > length) {
			barrow.position.copy(rest.position);
			barrow.quaternion.copy(rest.quaternion);
			this.jolting = null;
			return;
		}

		const share = 1 - Math.max(0, age) / length;
		const turn = new this.THREE.Quaternion().setFromAxisAngle(new this.THREE.Vector3(0, 0, 1), roll * Math.sin(age * rollPace) * share);

		barrow.position.copy(rest.position).applyQuaternion(turn);
		barrow.position.y += hop * Math.abs(Math.sin(age * hopPace)) * share;
		barrow.quaternion.copy(turn).multiply(rest.quaternion);

	}

	// Une caisse ne se porte que si la paire commune a celle du socle, par qui sort avec elle
	canCarry(role, pair) {
		return (this.people[role].carries !== null && Object.hasOwn(pair.index.models, 'caisse'));
	}

	/**
	 * La caisse que porte une personne, à la taille de celles de la palette, remplie de ce qu'elle emporte, montée dans son
	 * buste et cachée tant qu'elle ne la porte pas. La prise se lit sur le corps au repos, que `pose()` reprend ensuite à
	 * chaque pas.
	 */
	hold(role, body, pair) {

		const [[minX], [maxX]] = pair.index.models.caisse.box;

		const crate = this.figure.prop(pair, 'caisse', this.material, Object.hasOwn(TownPeople.CONTENTS, role) ? { contenu: TownPeople.CONTENTS[role] } : {});
		crate.scale.setScalar(TownVehicles.CRATE / (maxX - minX));
		crate.castShadow = true;
		crate.visible = false;

		// Le magasinier et le gardien tiennent la palette (`TownVehicles.placePallet()`, `placeStock()`) et non une caisse :
		// ils en gardent la prise, que leurs bras prennent quand ils portent, sans que la caisse se dessine, ni dans l'image
		// ni dans les ombres
		if(role === TownPeople.TENDER || role === TownPeople.STOCKER) {
			crate.layers.disableAll();
		}

		body.torso.add(crate);

		// `own` garde sa géométrie à elle : celle du vendeur se remplit de ce que l'acheteur emporte (`update()`)
		return { crate, own: crate.geometry, hold: this.figure.hold(body, crate) };

	}

	/**
	 * Ce que celui qui charge ou le second vendeur, `role`, porte en plus de la caisse `held` de ses mains, monté depuis la
	 * paire `pair` et caché tant qu'il ne le porte pas (`TownPeople.getHeld()`) : `piled`, les caisses posées sur elle pour
	 * une pile de `HAND_PILE`. La brouette que celui qui charge laisse à son poste y reste posée sur ses pieds, dans
	 * `parking`, null pour le second vendeur, qui n'en a pas.
	 */
	stack(role, { crate }, pair) {

		const [[, minY], [, maxY]] = pair.index.models.caisse.box;
		const height = maxY - minY;
		const contents = Object.hasOwn(TownPeople.CONTENTS, role) ? { contenu: TownPeople.CONTENTS[role] } : {};

		// Dans le repère de la caisse tenue, déjà à sa taille
		const piled = Array.from({ length: TownPeople.HAND_PILE - 1 }, (_, index) => {

			const piece = this.figure.prop(pair, 'caisse', this.material, contents);
			piece.position.set(0, (index + 1) * height, 0);
			piece.castShadow = true;
			piece.visible = false;
			crate.add(piece);

			return piece;

		});

		if(role !== TownPeople.LOADER) {
			return { piled, parking: null };
		}

		const parking = new this.THREE.Group();
		const { at, facing } = TownPeople.POSTS[role];

		parking.rotation.y = TownPeople.getHeading(at, facing);
		parking.scale.setScalar(TownPeople.SCALE);
		this.root.add(parking);

		return { piled, parking };

	}

	/**
	 * Pose la réserve du second vendeur, `reserve` (`getReserve()`), caisses de la paire `pair` à la taille de celles qu'il
	 * porte, leur long côté de travers à son cap, sur la terre du bourg.
	 */
	shelve({ at, heading }, pair) {

		const [[minX, minY], [maxX, maxY]] = pair.index.models.caisse.box;
		const [across, up] = TownPeople.RESERVE;
		const pile = new this.THREE.Group();

		pile.position.set(at[0], TownRoads.getHeight(this.earth, at), at[1]);
		pile.rotation.y = heading;
		pile.scale.setScalar(TownPeople.SCALE * TownVehicles.CRATE / (maxX - minX));

		for(let index = 0; index < across * up; index++) {

			const crate = this.figure.prop(pair, 'caisse', this.material);
			crate.position.set((Math.floor(index / up) - (across - 1) / 2) * (maxX - minX) * TownHarvest.GAP, index % up * (maxY - minY), 0);
			crate.castShadow = true;
			pile.add(crate);

		}

		this.root.add(pile);

	}

	/**
	 * Montre les caisses que celui qui charge, monté en `mounted`, tient à l'instant, `held` (`TownPeople.getHeld()`), et
	 * pose sa brouette à son poste quand il l'y laisse, ou la lui rend : posée là sur ses pieds et sa roue, à la hauteur où
	 * il la tient debout (`SceneCrew.place()`), elle ne bouge pas quand il la lâche ou la reprend à son poste.
	 */
	fill({ body, barrow, load: { piled, parking } }, { hands, isAway }) {

		piled.forEach((crate, index) => {
			crate.visible = (index < hands - 1);
		});

		if(barrow === null) {
			return;
		}

		const parent = isAway ? parking : body.root;

		if(barrow.parent === parent) {
			return;
		}

		parent.add(barrow);

		if(isAway) {

			const { at } = TownPeople.POSTS.loader;

			parking.position.set(at[0], TownRoads.getHeight(this.earth, at), at[1]);
			barrow.rotation.x = 0;
			barrow.position.copy(SceneCrew.place(this.THREE, barrow, 0, 0));

		}

	}

	/**
	 * Les coins de chaque convive de la fête des salaires monté, tel qu'il se tient à l'instant, qu'aucune étiquette ni
	 * bulle ne couvre (`TownScene.getProtectedBoxes()`). Ceux qui se tiennent debout, le dos au banc ou au bout de la table,
	 * et celui du barbecue, sortent de l'emprise de la table (`PARTY`). Aucun avant que la paire commune arrive.
	 */
	getGuestCorners() {

		const bounds = new this.THREE.Box3();

		return Object.entries(this.figures)
			.filter(([role]) => this.people[role].guest !== null)
			.map(([, { body }]) => {
				const { min, max } = bounds.setFromObject(body.root);
				return TownScene.getBox(min.x, max.x, min.z, max.z, max.y);
			});

	}

	/**
	 * La tête de chaque personne montée, où vise la foudre (`TownLightning`) : aucune avant que la paire commune arrive.
	 */
	getHeads() {
		return Object.values(this.figures).map(({ body }) => body.bones.tete);
	}

	/**
	 * La personne dont `head` est la tête : la racine de son corps, et ce qu'elle porte ou pousse sans en être, la caisse et
	 * la brouette, que la foudre laisse à leur place quand elle efface le reste (`TownLightning`).
	 */
	getFigure(head) {

		const { body, held, barrow } = Object.values(this.figures).find(({ body }) => body.bones.tete === head);

		const kept = (held === null) ? [] : [held.crate];

		if(barrow !== null) {
			kept.push(barrow);
		}

		return { root: body.root, kept };

	}

	/**
	 * Le visage de la personne dont `head` est la tête, l'émotion `emotion` par-dessus ce qu'elle fait, jusqu'à ce qu'elle
	 * revienne à null : la foudre la surprend (`TownLightning`).
	 */
	feel(head, emotion) {
		Object.values(this.figures).find(({ body }) => body.bones.tete === head).feeling = emotion;
	}

	/**
	 * Pose le corps de `mounted` dans la pose `name` de `pose()`, ou dans une de celles de la maquette (`ATTITUDES`),
	 * composée sur la sienne, à `seat` mètres de son modèle au-dessus du sol pour qui s'assied. Les coudes se plient sous
	 * une caisse portée. Rend de combien le corps descend, comme `pose()`.
	 */
	pose({ body }, name, seat, { phase, time, carry, push = null }) {

		const attitude = Object.hasOwn(TownPeople.ATTITUDES, name) ? TownPeople.ATTITUDES[name](time, phase) : { base: name };
		const { base, torso = null, twist = 0, head = [0, 0], right = null, left = null, elbows = null, legs = null, lift = 0 } = attitude;
		const sink = this.figure.pose(body, base, { phase, time, carry, push, height: seat, elbows: true });

		body.bones.tete.rotation.x = head[0];
		body.bones.tete.rotation.y = head[1];
		body.torso.rotation.y = twist;

		// Aucune pose ne penche le buste de côté : seule l'attente le fait (`updateIdle()`), par-dessus la pose qu'on lit ici
		body.torso.rotation.z = 0;

		if(torso !== null) {
			body.torso.rotation.x = torso;
		}

		[right, left].forEach((angles, index) => {
			if(angles !== null) {
				body.arms[index].rotation.set(angles[0], 0, angles[1]);
			}
		});

		if(elbows !== null) {
			body.elbows.forEach((elbow, index) => elbow.rotation.set(elbows[index][0], 0, elbows[index][1]));
		}

		if(legs !== null) {
			body.legs.forEach((leg, index) => {
				leg.rotation.x = legs[index];
			});
		}

		return sink + lift;

	}

	/**
	 * Pose chaque personne pour le calendrier à `year`. Les gestes au poste se posent sur ce que `pose()` rend, sans
	 * toucher aux jambes : debout, `pose()` ne rabaisse pas les pieds, et une jambe tournée les décollerait du sol. Seul le
	 * demi-accroupi les plie, en reprenant les jambes de l'accroupi de `pose()`, et `ground()` recale alors les semelles au sol.
	 */
	update(year, date = null) {

		const snowed = TownDecor.isSnowed(date);
		const rolled = this.played.at(TownVehicles.UNLOAD, year);

		for(const [role, mounted] of Object.entries(this.figures)) {

			const time = this.played.at(role, year);
			const person = this.people[role];
			const placed = TownPeople.placeAt(person, time, rolled);
			const stood = (snowed && person.aside !== null) ? TownPeople.stepAside(placed, person.aside) : placed;
			const posed = (this.posing === null) ? null : (this.posing.places[role] ?? null);
			const { x, z, heading: stepped, pose, phase, carry, kneel, salute, raise, jump, cheer, tend, point, bow, partner, mood, waiting, fade } = (posed === null) ? stood : TownPeople.getPosed(stood, posed, this.posing.share);
			const seat = (posed === null) ? person.seat : posed.seat;

			// À son poste, l'acheteur se tourne vers son voisin de queue et lui parle, ou regarde le comptoir
			const chat = (posed === null && pose === 'stand' && fade === null && x === person.at[0] && z === person.at[1]) ? this.getChat(role, time) : null;
			const heading = (chat === null) ? stepped : stepped + Math.atan2(Math.sin(chat.toward - stepped), Math.cos(chat.toward - stepped)) * chat.turn;

			// Le visage change d'un coup, sans se fondre (`figure.face()`), et seulement quand l'émotion change
			const emotion = (mounted.feeling === null) ? mood : mounted.feeling;

			if(emotion !== mounted.emotion) {
				this.figure.face(mounted.body, emotion);
				mounted.emotion = emotion;
			}

			// Une pose de la maquette bouge avec le temps, sans que rien d'autre ne change. Celui qui charge change aussi quand
			// ce qu'il porte change
			const clock = person.lively ? time : 0;
			const held = (mounted.load === null) ? null : TownPeople.getHeld(person, time);

			const isParked = (held !== null && held.isAway);
			const shown = [x, z, heading, pose, phase, carry, kneel, salute, raise, jump, cheer, tend, point, bow, partner, chat?.talk, chat?.listen, chat?.sway, fade?.share, Object.hasOwn(TownPeople.ATTITUDES, pose) ? clock : null, held?.hands, isParked].join(' ');

			// Une personne qui ne bouge pas ne change pas d'une image à l'autre : seules les autres sont reposées
			if(shown === mounted.shown) {
				continue;
			}

			mounted.shown = shown;

			const isHolding = (carry && mounted.held !== null);
			const { bones, torso, arms } = mounted.body;

			// Le vendeur prend sous l'étal la cagette remplie de ce que l'acheteur emporte : elle ne change pas de couleur
			// en changeant de mains
			if(mounted.held !== null && role === TownPeople.SELLER) {
				mounted.held.crate.geometry = this.figures[partner]?.held?.crate.geometry ?? mounted.held.own;
			}

			// Sous `prefers-reduced-motion`, l'accroupi de qui cueille ne bouge pas : un temps arrêté le fige. Debout, le buste et
			// les bras suivent l'attente de la maquette (`updateIdle()`), et `pose()` les pose à temps et phase nuls, sans son
			// souffle à elle
			const timing = (name, walked) => (name === 'stand') ? { phase: 0, time: 0 } : { phase: walked, time: clock };

			// Le passage d'une pose à l'autre : `pose()` écrit les os, donc la pose quittée se pose d'abord, ses angles se
			// relèvent, puis la nouvelle se pose et chaque angle se rapproche du sien, dans la même image
			let left = null;

			if(fade !== null) {
				const sink = this.pose(mounted, fade.pose, seat, { ...timing(fade.pose, fade.phase), carry: (fade.carry && mounted.held !== null) ? mounted.held : null });
				left = { sink, angles: TownPeople.getJoints(mounted.body).map(([object, axis]) => object[axis]) };
			}

			// Le demi-accroupi : l'accroupi plié à `kneel` donne les jambes, la pose debout les bras, qui tiennent la caisse
			let kneeled = null;

			if(kneel > 0) {
				this.figure.pose(mounted.body, 'crouch', { depth: kneel });
				kneeled = TownPeople.getLegs(mounted.body).map(bone => bone.rotation.x);
			}

			let sink = this.pose(mounted, pose, seat, { ...timing(pose, phase), carry: isHolding ? mounted.held : null, push: isParked ? null : mounted.push });

			if(kneeled !== null) {
				TownPeople.getLegs(mounted.body).forEach((bone, index) => {
					bone.rotation.x = kneeled[index];
				});
			}

			if(left !== null) {

				const share = MapScene.smooth(0, 1, fade.share);

				TownPeople.getJoints(mounted.body).forEach(([object, axis], index) => {
					object[axis] = left.angles[index] + (object[axis] - left.angles[index]) * share;
				});

				sink = left.sink + (sink - left.sink) * share;

			}

			// Des jambes composées de deux poses ne descendent comme aucune des deux, et pendant un passage, des angles mêlés ne
			// descendent pas de la moyenne des deux descentes : le corps se recale sur ses pieds tels qu'ils sont posés
			if(kneeled !== null) {
				sink = this.figure.ground(mounted.body);
			}

			if(mounted.barrow !== null && isParked === false) {
				SceneCrew.tilt(this.THREE, mounted.barrow, pose, sink);
				mounted.rest = { position: mounted.barrow.position.clone(), quaternion: mounted.barrow.quaternion.clone() };
			}

			torso.rotation.x += kneel * TownPeople.KNEEL_BEND + cheer * TownPeople.LEAN + bow * TownPeople.PAY_BOW + point * TownPeople.POINT[1];

			// La remise se compose au monde, entre deux corps posés : la racine se pose avant elle
			mounted.body.root.position.set(x, TownRoads.getHeight(this.earth, [x, z]) + (sink + jump * TownPeople.JUMP) * TownPeople.SCALE, z);
			mounted.body.root.rotation.y = heading;

			if(tend > 0 && mounted.held !== null && partner !== null && this.people[partner] !== undefined) {
				const { x: toX, z: toZ } = TownPeople.placeAt(this.people[partner], time, rolled);
				this.handOver(mounted, [toX, toZ], tend, isHolding);
			}

			// Le choix : le bras droit montre les cagettes, la tête relevée vers le vendeur
			if(point > 0) {
				arms[0].rotation.x += (TownPeople.POINT[0] - arms[0].rotation.x) * point;
				bones.tete.rotation.x -= point * TownPeople.POINT[1];
			}

			// La conversation : qui parle bat du bras droit, qui écoute hoche la tête, et chacun se porte d'une jambe sur l'autre
			if(chat !== null) {
				arms[0].rotation.x += TownPeople.CHAT[1] * chat.talk * (.7 + .3 * Math.sin(time * 6.3 + person.phase));
				bones.tete.rotation.x += TownPeople.CHAT[2] * chat.listen * Math.sin(time * 4.1 + person.phase);
				torso.rotation.y += TownPeople.CHAT[3] * chat.sway;
			}

			// Le bras droit levé, la main qui s'agite
			if(salute > 0) {
				arms[0].rotation.z = -raise;
			}

			// Les deux bras au-dessus de la tête, s'ils ne tiennent rien
			if(cheer > 0 && isHolding === false) {
				arms.forEach((arm, index) => {
					arm.rotation.x += (TownPeople.CHEER[0] - arm.rotation.x) * cheer;
					arm.rotation.z += (((index === 0) ? -1 : 1) * TownPeople.CHEER[1] - arm.rotation.z) * cheer;
				});
			}

			mounted.isHolding = isHolding;
			mounted.isFree = (pose === 'stand' && fade === null && isHolding === false && kneel === 0 && salute === 0 && cheer === 0 && tend === 0 && point === 0 && bow === 0 && x === person.at[0] && z === person.at[1]);

			if(mounted.held !== null) {
				mounted.held.crate.visible = isHolding;
			}

			if(held !== null) {
				this.fill(mounted, held);
			}

			// Sur la photo, chacun tient la pose qu'on prend : l'attente ne la retouche pas
			mounted.still = (posed === null) ? this.getStill(mounted.body, pose, fade, waiting, isHolding) : null;

		}

	}

	/**
	 * La conversation de l'acheteur `role` à son poste, à l'instant `time` de la scène, null pour qui n'a pas de voisin de
	 * queue (`CHATS`) : `toward`, le cap vers son voisin, `turn`, de 0 à 1, la part dont il s'y tourne, `talk` et `listen`,
	 * de 0 à 1, la part dont il parle et dont il écoute, et `sway`, de -1 à 1, son buste d'une jambe sur l'autre. Il se
	 * tourne vers son voisin quand ils sont tous deux à leur poste, en `TURN` secondes depuis le retour du dernier, et s'en
	 * détourne d'autant quand l'autre part. Tout s'efface dans les `TURN` secondes autour de ses propres départ et retour :
	 * il part et rentre du cap et de la pose de son poste, sans qu'un geste saute. Tout se lit de l'instant, sans rien garder
	 * d'une image à l'autre : un mois choisi rend la même image que la lecture qui y passe.
	 */
	getChat(role, time) {

		if(Object.hasOwn(TownPeople.CHATS, role) === false || this.people[role].lively === false) {
			return null;
		}

		const person = this.people[role];
		const other = this.people[TownPeople.CHATS[role]];
		const smooth = share => MapScene.smooth(0, 1, share);

		const back = Math.max(-Infinity, ...person.outings.map(([, end]) => end).filter(end => end <= time));
		const leave = Math.min(Infinity, ...person.outings.map(([start]) => start).filter(start => start > time));
		const present = Math.min(smooth((time - back) / TownPeople.TURN), smooth((leave - time) / TownPeople.TURN));
		const sway = Math.sin(time * 1.3 + person.phase * 2.1) * present;

		if(other === undefined) {
			return { toward: 0, turn: 0, talk: 0, listen: 0, sway };
		}

		const isHome = (who, at) => who.outings.every(([start, end]) => at < start || at >= end);

		// La part dont il est tourné vers l'autre à `at`, tous deux à leur poste depuis le dernier retour
		const facing = at => {
			const since = Math.max(-Infinity, ...[...person.outings, ...other.outings].map(([, back]) => back).filter(back => back <= at));
			return smooth((at - since) / TownPeople.TURN);
		};

		let turn = 0;

		if(isHome(person, time) && isHome(other, time)) {
			turn = facing(time) * present;
		} else if(isHome(person, time)) {
			const [left] = other.outings.find(([start, end]) => start <= time && time < end);
			turn = (isHome(person, left) ? facing(left) : 0) * (1 - smooth((time - left) / TownPeople.TURN)) * present;
		}

		// Chacun son tour de parole, le premier des deux par l'ordre des rôles aux tours pairs, sur une horloge que le tirage
		// de la paire décale de celle de l'autre paire
		const [period] = TownPeople.CHAT;
		const first = [role, TownPeople.CHATS[role]].sort()[0];
		const clock = time + TownPeople.getRandom(first)() * period;
		const speaking = (Math.floor(clock / period) % 2 === 0) === (role === first);
		const share = TownAnimals.bump(clock % period, period, .4, .4) * turn;

		return { toward: TownPeople.getHeading(person.at, other.at), turn, talk: speaking ? share : 0, listen: speaking ? 0 : share, sway };

	}

	/**
	 * La remise de la cagette entre `mounted`, monté et posé, et celui qui se tient en `[toX, toZ]`, au plus fort quand
	 * `tend` vaut 1 : la cagette va de la place où la tiennent ses bras (`figure.hold()`) au milieu des deux, son dessous à
	 * `HAND_OVER` mètres du sol, son long côté de l'un à l'autre, et chacun en prend le bout de son côté, bras tendus sur ses
	 * grands côtés, le buste penché ce qu'il faut pour y arriver (`LEAN_MOST`). Les bras vont de la pose à cette prise au
	 * prorata de `tend`. Au plus fort, les cagettes des deux sont au même endroit : elle change de mains sans sauter. Celle de
	 * qui a les mains vides suit le même chemin, cachée, pour qu'il la trouve où l'autre la lâche.
	 */
	handOver(mounted, [toX, toZ], tend, isHolding) {

		const { THREE } = this;
		const { body: { root, torso, arms, elbows }, held: { crate, hold } } = mounted;

		if(isHolding === false) {
			crate.position.set(0, hold.high - hold.height / 2, hold.depth);
			crate.rotation.set(0, Math.PI / 2, 0);
		}

		root.updateMatrixWorld(true);

		const rest = { position: new THREE.Vector3(), quaternion: new THREE.Quaternion(), scale: new THREE.Vector3() };
		crate.matrixWorld.decompose(rest.position, rest.quaternion, rest.scale);

		// Au plus fort, le long côté de la cagette, son x, va de l'un à l'autre, dans celui des deux sens le plus près du sien :
		// une caisse retournée bout pour bout est la même. Son origine est son dessous, comme celle de tout modèle du socle
		const meet = new THREE.Vector3((root.position.x + toX) / 2, 0, (root.position.z + toZ) / 2);
		meet.y = TownRoads.getHeight(this.earth, [meet.x, meet.z]) + TownPeople.HAND_OVER;

		const along = Math.atan2(root.position.z - toZ, toX - root.position.x);
		const yaw = new THREE.Euler().setFromQuaternion(rest.quaternion, 'YXZ').y;
		const top = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(0, 1, 0), (Math.cos(along - yaw) >= 0) ? along : along + Math.PI);
		const placed = new THREE.Matrix4().compose(rest.position.clone().lerp(meet, tend), rest.quaternion.clone().slerp(top, tend), rest.scale);

		// Les mains : au bout de la cagette le plus près de lui, à `GRIP` de ce bout, à mi-hauteur de ses grands côtés,
		// chacune décalée de sa demi-largeur pour que son bord intérieur la touche, comme la prise de `figure.hold()`
		if(crate.geometry.boundingBox === null) {
			crate.geometry.computeBoundingBox();
		}

		const { min, max } = crate.geometry.boundingBox;
		const units = rest.scale.x / torso.matrixWorld.getMaxScaleOnAxis();
		const grip = TownPeople.GRIP / rest.scale.x;
		const ends = [min.x + grip, max.x - grip];
		const middle = new THREE.Vector3((min.x + max.x) / 2, (min.y + max.y) / 2, (min.z + max.z) / 2);
		const end = ends.map(x => new THREE.Vector3(x, middle.y, middle.z).applyMatrix4(placed)).map(point => Math.hypot(point.x - root.position.x, point.z - root.position.z));
		const near = ends[(end[0] <= end[1]) ? 0 : 1];
		const width = (max.z - min.z) * units;

		const sides = hold.hands.map(({ arm, across }) => {
			const outside = (Math.abs(across + arm.position.x) - width / 2) / units;
			return [min.z - outside, max.z + outside].map(side => new THREE.Vector3(near, middle.y, side).applyMatrix4(placed));
		});

		// Le premier bras prend le grand côté le plus près de son épaule, le second l'autre
		const shoulder = hold.hands[0].arm.getWorldPosition(new THREE.Vector3());
		const first = (shoulder.distanceTo(sides[0][0]) <= shoulder.distanceTo(sides[0][1])) ? 0 : 1;
		const grips = [sides[0][first], sides[1][1 - first]];

		// Le buste se penche du moins qu'il faut pour que les deux mains, bras tendus, arrivent à leur prise
		const base = torso.rotation.x;
		const lengths = hold.hands.map(({ hand }) => hand.length());

		const inTorso = lean => {
			torso.rotation.x = base + lean;
			torso.updateMatrixWorld(true);
			const inverse = torso.matrixWorld.clone().invert();
			return grips.map(point => point.clone().applyMatrix4(inverse));
		};

		const isShort = lean => inTorso(lean).some((point, index) => point.distanceTo(hold.hands[index].arm.position) > lengths[index]);

		let lean = 0;

		if(isShort(TownPeople.LEAN_MOST)) {
			lean = TownPeople.LEAN_MOST;
		} else if(isShort(0)) {

			let [low, high] = [0, TownPeople.LEAN_MOST];

			for(let step = 0; step < 12; step++) {
				const half = (low + high) / 2;
				[low, high] = isShort(half) ? [half, high] : [low, half];
			}

			lean = high;

		}

		const points = inTorso(lean);

		hold.hands.forEach(({ arm, hand }, index) => {
			const reached = points[index].clone().sub(arm.position);
			const { forward, inward } = TownPeople.reach(hand, reached.x, reached.y);
			arm.rotation.x += (forward - arm.rotation.x) * tend;
			arm.rotation.z += (inward - arm.rotation.z) * tend;
		});

		elbows?.forEach(elbow => {
			elbow.rotation.x *= 1 - tend;
		});

		new THREE.Matrix4().copy(torso.matrixWorld).invert().multiply(placed).decompose(crate.position, crate.quaternion, crate.scale);

	}

	/**
	 * Les deux angles d'épaule, en avant (x) et vers le corps (z), qui posent la main d'un bras tendu, `hand` au repos, à
	 * `across` de côté et `height` de hauteur de l'épaule, la profondeur découlant de la longueur du bras. C'est le calcul de
	 * `reach()` du socle (`figure.js`), refait ici : un module du socle ne rend que les clés de sa fabrique, que
	 * `ExportSentinel` tient, et `sceneCreateFigure()` n'expose pas celui-là. La copie tombe le jour où il l'exposera.
	 */
	static reach(hand, across, height) {

		const clamp = k => Math.max(-1, Math.min(1, k));
		const front = Math.hypot(hand.x, hand.y);
		const frontAngle = Math.atan2(hand.y, hand.x);
		const inward = -Math.acos(clamp(across / front)) - frontAngle;
		const down = front * Math.sin(inward + frontAngle);
		const side = Math.hypot(down, hand.z);
		const sideAngle = Math.atan2(hand.z, down);
		const forward = Math.acos(clamp(height / side)) - sideAngle;

		return { forward: Math.atan2(Math.sin(forward), Math.cos(forward)), inward };

	}

	/**
	 * Ce que `updateIdle()` écrit par-dessus la pose que `update()` vient de donner à `body` : les angles de cette pose, d'où
	 * il repart à chaque image, et la part de l'attente que la pose `pose` laisse (`IDLE_POSES`), mêlée à celle de la pose
	 * quittée pendant un passage. `breathing` est la part du souffle, `resting` celle des gestes, de la tête et du poids
	 * d'une jambe sur l'autre, `standing` celle de la hauteur. `free` dit si les bras sont libres, sans caisse à tenir.
	 */
	getStill(body, pose, fade, waiting, isHolding) {

		const { torso, arms, elbows, bones, root } = body;

		const weigh = name => [(name === 'walk') ? 0 : 1, TownPeople.IDLE_POSES.includes(name) ? 1 : 0, (name === 'stand') ? 1 : 0];
		const shares = weigh(pose).map(share => share * waiting);
		const [breathing, resting, standing] = (fade === null) ? shares : weigh(fade.pose).map((left, index) => left + (shares[index] - left) * MapScene.smooth(0, 1, fade.share));

		return {
			base: [torso.rotation.x, bones.tete.rotation.x, bones.tete.rotation.y, arms[0].rotation.x, arms[0].rotation.z, arms[1].rotation.x, (elbows === null) ? 0 : elbows[0].rotation.x, root.position.y],
			breathing,
			resting,
			standing,
			free: (isHolding === false)
		};

	}

	/**
	 * L'attente de chacun à l'instant `now` de l'horloge de la page, en millisecondes, par-dessus la pose du poste : le
	 * souffle, la tête qui cherche, le poids d'une jambe sur l'autre et la hauteur (`figure.idle()`), et le geste que son
	 * tirage lui donne à cet instant (`getGestures()`). Chaque os repart des angles de la pose (`getStill()`) : rien ne
	 * s'accumule d'une image à l'autre, que la personne ait été reposée ou non. Elle se joue scène en pause comme en lecture,
	 * avant le jonglage et le salut, qui la recouvrent. Sous `prefers-reduced-motion`, rien ne s'écrit. Chacun la décale de
	 * `idlePhase`, tirée de son rôle et non de la place de son poste comme `beat`, parce que deux voisins proches y prennent
	 * presque le même déphasage.
	 */
	updateIdle(now) {

		if(this.moving === false) {
			return;
		}

		const seconds = now / 1000;

		for(const [role, mounted] of Object.entries(this.figures)) {

			const { still, body, idlePhase } = mounted;

			if(still === null) {
				continue;
			}

			const { torso, arms, elbows, bones, root } = body;
			const [torsoX, headX, headY, rightX, rightZ, leftX, elbowX, rootY] = still.base;

			// Un geste ne commence ni ne se poursuit hors de l'attente : en marche, il ne se voit pas
			const { name, age } = (still.resting > 0) ? TownPeople.getGesture(this.gestures[role], seconds, this.figure.gestures.length) : TownPeople.NO_GESTURE;
			const idle = this.figure.idle(seconds, { phase: idlePhase, gesture: name, age, toward: (name === 'glance') ? this.getToward(body) : 0 });
			const [reachX, reachZ] = idle.reach.right ?? [null, null];

			const share = idle.share * still.resting;
			const lead = (base, target) => (target === null) ? base : base + (target - base) * share;

			torso.rotation.x = torsoX + idle.torso[0] * still.breathing;
			torso.rotation.z = idle.torso[1] * still.resting;
			bones.tete.rotation.x = lead(headX, idle.reach.head[0]);
			bones.tete.rotation.y = lead(headY + idle.head[1] * still.resting, idle.reach.head[1]);
			root.position.y = rootY + idle.lift * still.standing * TownPeople.SCALE;

			// Qui tient une caisse la garde à deux mains : ni souffle aux bras, ni geste de la main
			if(still.free === false) {
				continue;
			}

			arms[0].rotation.x = lead(rightX + idle.arms[0] * still.breathing, reachX);
			arms[0].rotation.z = lead(rightZ, reachZ);
			arms[1].rotation.x = leftX + idle.arms[1] * still.breathing;

			if(elbows !== null) {
				elbows[0].rotation.x = lead(elbowX, idle.reach.elbow);
			}

		}

	}

	/**
	 * Le tour de tête de `body` vers la personne montée la plus proche à moins de `NEIGHBOUR` mètres, dans le repère de son
	 * corps, ou 0 sans personne à regarder : celle qui est là à l'instant, pas forcément le voisin de poste.
	 */
	getToward(body) {

		const { x, z } = body.root.position;

		let nearest = null;
		let distance = TownPeople.NEIGHBOUR;

		for(const { body: other } of Object.values(this.figures)) {

			const gap = Math.hypot(other.root.position.x - x, other.root.position.z - z);

			if(other !== body && gap < distance) {
				nearest = other;
				distance = gap;
			}

		}

		if(nearest === null) {
			return 0;
		}

		const turn = Math.atan2(nearest.root.position.x - x, nearest.root.position.z - z) - body.root.rotation.y;

		return Math.atan2(Math.sin(turn), Math.cos(turn));

	}

	/**
	 * Le geste de l'attente qui se joue à `seconds` dans `list` (`getGestures()`), `{ name, age }`, `NO_GESTURE` entre deux : le
	 * dernier commencé sur le tour de `GESTURE_CYCLE` secondes, celui de la fin du tour précédent avant le premier, tant que
	 * son âge reste sous `length`.
	 */
	static getGesture(list, seconds, length) {

		if(list.length === 0) {
			return TownPeople.NO_GESTURE;
		}

		const cycle = TownPeople.GESTURE_CYCLE;
		const at = ((seconds % cycle) + cycle) % cycle;
		const started = list.findLast(([start]) => start <= at);
		const [start, name] = (started === undefined) ? [list.at(-1)[0] - cycle, list.at(-1)[1]] : started;

		return (at - start < length) ? { name, age: at - start } : TownPeople.NO_GESTURE;

	}

	/**
	 * Les gestes de l'attente de chaque rôle de `people`, `[début, geste]` dans l'ordre, sur un tour de `GESTURE_CYCLE`
	 * secondes, chaque geste durant `length` secondes. Chacun tire de son rôle ses écarts, entre les bornes de
	 * `GESTURE_GAP`, qui font le tour juste, le premier début et chaque geste. Les gestes se donnent dans l'ordre de leur
	 * début, tous rôles mêlés : celui qu'un voisin fait déjà pendant ce temps passe au suivant de la liste du rôle, et un
	 * geste que tous ses voisins prennent ne se fait pas.
	 */
	static getGestures(people, length) {

		const cycle = TownPeople.GESTURE_CYCLE;
		const roles = Object.keys(people);
		const neighbours = Object.fromEntries(roles.map(role => [role, roles.filter(other => other !== role && Math.hypot(people[role].at[0] - people[other].at[0], people[role].at[1] - people[other].at[1]) < TownPeople.NEIGHBOUR)]));

		const starts = roles.flatMap(role => {

			const random = TownPeople.getRandom(role);
			let at = random() * TownPeople.GESTURE_GAP[1];

			return TownPeople.getGaps(random).map(gap => {
				const start = at % cycle;
				at += gap;
				return [role, start, random];
			});

		}).sort(([, first], [, second]) => first - second);

		// Deux gestes se recouvrent quand leurs débuts sont à moins d'un geste l'un de l'autre, sur le tour
		const overlaps = (first, second) => {
			const apart = Math.abs(first - second) % cycle;
			return Math.min(apart, cycle - apart) < length;
		};

		const given = Object.fromEntries(roles.map(role => [role, []]));

		for(const [role, start, random] of starts) {

			const choices = TownPeople.getGestureChoices(role, neighbours[role].length > 0);
			const busy = neighbours[role].flatMap(other => given[other].filter(([at]) => overlaps(at, start)).map(([, name]) => name));
			const first = Math.floor(random() * choices.length);
			const name = choices.map((_, index) => choices[(first + index) % choices.length]).find(choice => busy.includes(choice) === false);

			if(name !== undefined) {
				given[role].push([start, name]);
			}

		}

		return Object.fromEntries(roles.map(role => [role, given[role].sort(([first], [second]) => first - second)]));

	}

	// Les gestes que peut faire `role` : le verre levé pour qui est de la fête, et le regard pour qui a un voisin à regarder
	static getGestureChoices(role, hasNeighbour) {

		const choices = Object.hasOwn(TownPeople.PARTY, role) ? TownPeople.GESTURES_PARTY : TownPeople.GESTURES_TOWN;

		return hasNeighbour ? choices : choices.filter(choice => choice !== 'glance');

	}

	/**
	 * Les écarts entre deux gestes d'un tour, tirés par `random` entre les bornes de `GESTURE_GAP`, en nombre qui met leur
	 * moyenne au milieu des bornes, puis ramenés ensemble jusqu'à faire le tour juste, chacun restant entre les bornes.
	 */
	static getGaps(random) {

		const [low, high] = TownPeople.GESTURE_GAP;
		const count = Math.round(TownPeople.GESTURE_CYCLE / ((low + high) / 2));
		const clamp = gap => Math.max(low, Math.min(high, gap));

		let gaps = Array.from({ length: count }, () => low + (high - low) * random());

		// Chaque passe reporte ce qui manque au tour sur les écarts qui peuvent encore bouger dans ce sens ; une borne atteinte
		// renvoie son reste à la passe suivante
		for(let pass = 0; pass < 8; pass++) {

			const missing = TownPeople.GESTURE_CYCLE - gaps.reduce((sum, gap) => sum + gap, 0);
			const movable = gaps.filter(gap => (missing > 0) ? gap < high : gap > low).length;

			if(Math.abs(missing) < 1e-9 || movable === 0) {
				break;
			}

			gaps = gaps.map(gap => (((missing > 0) ? gap < high : gap > low) ? clamp(gap + missing / movable) : gap));

		}

		return gaps;

	}

	// Un tirage propre à `role`, toujours le même : celui du plateau (`MapSceneCrops.random()`), semé du nom du rôle
	static getRandom(role) {
		return MapSceneCrops.random([...role].reduce((hash, character) => Math.imul(hash ^ character.charCodeAt(0), 16777619), 2166136261));
	}

	/**
	 * Ce que fait celui qui grille, `placed` par `placeAt()`, quand le bonhomme de neige a pris la place du barbecue : il se
	 * tient à `aside` de son poste, `[x, z]` en mètres du plateau, et attend debout au lieu de retourner ce qui cuit. Ses
	 * autres tours se décalent d'autant et gardent leur pose, comme dans la maquette (`scenettes.js:186`).
	 */
	static stepAside(placed, [asideX, asideZ]) {

		const still = pose => (pose === 'grill') ? 'stand' : pose;

		return { ...placed, x: placed.x + asideX, z: placed.z + asideZ, pose: still(placed.pose), fade: (placed.fade === null) ? null : { ...placed.fade, pose: still(placed.fade.pose) } };

	}

	// Les cuisses et les genoux, que l'accroupi plie autour de x
	static getLegs({ legs, knees }) {
		return [...legs, ...(knees ?? [])];
	}

	// Les os et la hauteur du buste que règle `pose()`, `[objet, axe]` : le passage d'une pose à l'autre mêle chacun
	static getJoints({ legs, knees, arms, elbows, torso, bones }) {
		return [
			...legs.map(leg => [leg.rotation, 'x']),
			...(knees ?? []).map(knee => [knee.rotation, 'x']),
			...arms.flatMap(arm => [[arm.rotation, 'x'], [arm.rotation, 'z']]),
			...elbows.flatMap(elbow => [[elbow.rotation, 'x'], [elbow.rotation, 'z']]),
			[torso.rotation, 'x'],
			[torso.rotation, 'y'],
			[torso.position, 'y'],
			[bones.tete.rotation, 'x'],
			[bones.tete.rotation, 'y']
		];
	}

	// `TownScene.close()` ne rend que les géométries de ce qu'il trouve dans la scène : la matière des corps, celles des balles
	// et les visages qu'aucun corps ne montre, ceux du repos et des émotions peints à part, se rendent ici
	dispose() {

		// Les convives qui attendent leur tour ne s'attablent plus
		if(this.avatars !== null) {
			this.avatars.closed = true;
		}

		this.material?.dispose();
		this.ballMaterials.forEach(material => material.dispose());

		// La caisse du vendeur peut se fermer remplie de celle d'un acheteur : la sienne ne serait plus dans la scène
		this.figures[TownPeople.SELLER]?.held?.own.dispose();

		for(const { body: { face } } of Object.values(this.figures)) {
			if(face !== null) {
				[face.rest, ...Object.values(face.painted)].forEach(geometry => geometry.dispose());
			}
		}

	}

}
