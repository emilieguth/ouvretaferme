/**
 * Le mouvement d'un véhicule du bourg : un trajet fait de droites et d'arcs, des passages planifiés dans l'exercice, et
 * la distance où il se tient sur son trajet à un instant donné.
 *
 * Tout est une fonction du temps, sans hasard ni état : la barre des mois et la pause rendent un instant sans rien
 * rejouer. Ni three ni document ici, pour que ces calculs se jouent seuls.
 *
 * Repère du bourg : x vers l'est, z vers le sud, en mètres. Un cap est la rotation autour de la verticale d'un modèle dont
 * l'avant regarde vers l'est.
 */
class TownMotion {

	// La part d'une traite passée à prendre sa vitesse, et autant à la rendre
	static RAMP = .25;

	// L'écart entre deux points d'un arc, en mètres : au-delà, le cap d'un véhicule tourne par à-coups
	static STEP = .5;

	// En deçà de cet angle, en radians, deux droites qui se suivent n'en font qu'une
	static STRAIGHT = .02;

	// Le plus court chemin (`getShortest()`), comme dans la maquette (`piles.js`) : jusqu'où chercher la case libre la
	// plus proche d'un bout, en cases d'un mètre, et le pas où se vérifie une droite entre deux coudes, en mètres
	static SEARCH = 20;
	static SIGHT = .5;

	/**
	 * L'allure d'une traite : la part du chemin faite à la part `k` du temps. Une vitesse de croisière tenue d'un bout à
	 * l'autre, prise puis rendue sur la part `ramp` du temps chacune : le véhicule part et arrive à vitesse nulle, et ni
	 * sa vitesse ni son accélération ne sautent.
	 */
	static ease(k, ramp) {

		k = Math.min(1, Math.max(0, k));

		const rise = part => ramp * part ** 3 * (1 - part / 2) / (1 - ramp);

		if(k < ramp) {
			return rise(k / ramp);
		} else if(k > 1 - ramp) {
			return 1 - rise((1 - k) / ramp);
		} else {
			return (k - ramp / 2) / (1 - ramp);
		}

	}

	/**
	 * Arrondit les coins d'un tracé, et non un nombre : chaque coin des points de passage `[x, z]` devient un arc tangent
	 * à ses deux droites, de rayon `radius`, réduit là où une droite est trop courte pour le tenir. Rend des points
	 * `[x, z, cap]`, serrés dans les arcs.
	 *
	 * Une droite que deux coins se partagent donne sa moitié à chacun, celle du départ et celle de l'arrivée se donnent
	 * entières : deux coins droits écartés de deux rayons font ainsi un demi-tour.
	 */
	static round(points, radius) {

		const unit = ([fromX, fromZ], [toX, toZ]) => {
			const length = Math.hypot(toX - fromX, toZ - fromZ);
			return [(toX - fromX) / length, (toZ - fromZ) / length, length];
		};

		const getYaw = (x, z) => Math.atan2(-z, x);

		const [startX, startZ] = unit(points[0], points[1]);
		const rounded = [[...points[0], getYaw(startX, startZ)]];

		for(let index = 1; index < points.length - 1; index++) {

			const [x, z] = points[index];
			const [beforeX, beforeZ, before] = unit(points[index - 1], points[index]);
			const [afterX, afterZ, after] = unit(points[index], points[index + 1]);

			const angle = Math.acos(Math.min(1, Math.max(-1, beforeX * afterX + beforeZ * afterZ)));

			if(angle < TownMotion.STRAIGHT) {
				continue;
			}

			const tangent = Math.min(
				radius * Math.tan(angle / 2),
				(index === 1) ? before : before / 2,
				(index === points.length - 2) ? after : after / 2
			);

			const reach = tangent / Math.tan(angle / 2);

			// Le côté où le tracé tourne : 1 quand le cap va vers le sud depuis l'est
			const side = Math.sign(beforeX * afterZ - beforeZ * afterX);

			const fromX = x - beforeX * tangent;
			const fromZ = z - beforeZ * tangent;
			const centerX = fromX - beforeZ * reach * side;
			const centerZ = fromZ + beforeX * reach * side;
			const from = Math.atan2(fromZ - centerZ, fromX - centerX);

			const steps = Math.max(2, Math.ceil(angle * reach / TownMotion.STEP));

			for(let step = 0; step <= steps; step++) {

				const turned = side * angle * step / steps;

				rounded.push([
					centerX + reach * Math.cos(from + turned),
					centerZ + reach * Math.sin(from + turned),
					getYaw(beforeX * Math.cos(turned) - beforeZ * Math.sin(turned), beforeX * Math.sin(turned) + beforeZ * Math.cos(turned))
				]);

			}

		}

		const [endX, endZ] = unit(points.at(-2), points.at(-1));
		rounded.push([...points.at(-1), getYaw(endX, endZ)]);

		return rounded;

	}

	/**
	 * Les tronçons des points `[x, z]` coupés aux rangs `cusps`, où le véhicule change de sens : le point d'un
	 * rebroussement finit un tronçon et commence le suivant.
	 */
	static getSections(points, cusps = []) {

		const bounds = [0, ...cusps, points.length - 1];

		return bounds.slice(1).map((end, section) => points.slice(bounds[section], end + 1));

	}

	/**
	 * Le trajet qui passe par les points `[x, z]`, coins arrondis au rayon `radius` : sa longueur, `at(distance)`, qui rend
	 * `[x, z, cap]` à cette distance du départ, et `getDistance([x, z], after)`, la distance où il passe au plus près d'un
	 * point, au-delà de `after` mètres. Avant le départ et après l'arrivée, le trajet se prolonge tout droit : c'est là que
	 * se tient une remorque quand son tracteur est au bout. Un trajet fermé, qui finit où il part, reprend plutôt sa fin
	 * avant son départ : la remorque d'un tracteur garé à son départ s'y tient comme à son retour.
	 *
	 * `cusps` sont les rangs des points où le véhicule change de sens. Chaque tronçon s'arrondit seul, un coin arrondi à
	 * travers un rebroussement faisant une boucle, et un tronçon sur deux, à partir du second, se roule en marche arrière :
	 * le cap y regarde à l'opposé du sens du trajet. `cusps` rend leurs distances.
	 */
	static getPath(points, radius, cusps = []) {

		const rounded = [];
		const ends = [];

		TownMotion.getSections(points, cusps).forEach((line, section) => {

			const turn = (section % 2 === 1) ? Math.PI : 0;
			const part = TownMotion.round(line, radius).map(([x, z, yaw]) => [x, z, Math.atan2(Math.sin(yaw + turn), Math.cos(yaw + turn))]);

			// Le point du rebroussement est le dernier du tronçon d'avant, au cap où le véhicule s'y arrête
			rounded.push(...((section === 0) ? part : part.slice(1)));
			ends.push(rounded.length - 1);

		});

		const closed = (points.length > 2 && points[0].join() === points.at(-1).join());

		let length = 0;

		const distances = rounded.map(([x, z], index) => {

			if(index > 0) {
				length += Math.hypot(x - rounded[index - 1][0], z - rounded[index - 1][1]);
			}

			return length;

		});

		const at = distance => {

			if(closed && distance < 0) {
				distance += length;
			}

			if(distance <= 0 || distance >= length) {

				const [x, z, yaw] = (distance <= 0) ? rounded[0] : rounded.at(-1);
				const beyond = (distance <= 0) ? distance : distance - length;

				return [x + Math.cos(yaw) * beyond, z - Math.sin(yaw) * beyond, yaw];

			}

			let low = 0;
			let high = distances.length - 1;

			while(high - low > 1) {

				const middle = (low + high) >> 1;

				if(distances[middle] <= distance) {
					low = middle;
				} else {
					high = middle;
				}

			}

			const [fromX, fromZ, fromYaw] = rounded[low];
			const [toX, toZ, toYaw] = rounded[high];
			const part = (distance - distances[low]) / (distances[high] - distances[low]);

			// Par le plus court des deux sens : un cap passe de -π à π sans faire un tour
			const turn = Math.atan2(Math.sin(toYaw - fromYaw), Math.cos(toYaw - fromYaw));

			return [fromX + (toX - fromX) * part, fromZ + (toZ - fromZ) * part, fromYaw + turn * part];

		};

		// Au plus près parmi les points du tracé arrondi : le bout d'une droite ou un point d'un arc, jamais le milieu d'une droite.
		// Un trajet qui repasse par le même coin le trouve à son second passage en ne cherchant qu'au-delà de `after` mètres
		const getDistance = ([x, z], after = 0) => {

			let nearest = distances.findIndex(distance => distance >= after);

			rounded.forEach(([pointX, pointZ], index) => {
				if(distances[index] >= after && Math.hypot(pointX - x, pointZ - z) < Math.hypot(rounded[nearest][0] - x, rounded[nearest][1] - z)) {
					nearest = index;
				}
			});

			return distances[nearest];

		};

		return { length, at, getDistance, cusps: ends.slice(0, -1).map(index => distances[index]) };

	}

	/**
	 * Le plus court chemin de `from` à `to`, `[x, z]`, sur une grille d'un mètre dont `isFree(x, z)` dit les cases
	 * libres, de la case libre la plus proche de l'un à celle de l'autre, puis tendu : ne restent que les coudes d'où
	 * l'on voit le suivant. Null quand rien ne mène de l'un à l'autre. `mask` garde ce que `isFree()` a dit de chaque
	 * case, pour un autre chemin sur la même grille.
	 */
	static getShortest(from, to, isFree, mask = new Map()) {

		// Une case se range sous un nombre, que `Map` compare sans rien construire
		const key = (x, z) => (x + 32768) * 65536 + z + 32768;

		const free = (x, z) => {

			const cell = key(x, z);

			if(mask.has(cell) === false) {
				mask.set(cell, isFree(x, z));
			}

			return mask.get(cell);

		};

		const getNearest = ([x, z]) => {

			const [centerX, centerZ] = [Math.round(x), Math.round(z)];

			for(let reach = 0; reach <= TownMotion.SEARCH; reach++) {

				let nearest = null;

				for(let cellX = centerX - reach; cellX <= centerX + reach; cellX++) {
					for(let cellZ = centerZ - reach; cellZ <= centerZ + reach; cellZ++) {
						if(free(cellX, cellZ) && (nearest === null || Math.hypot(cellX - x, cellZ - z) < Math.hypot(nearest[0] - x, nearest[1] - z))) {
							nearest = [cellX, cellZ];
						}
					}
				}

				if(nearest !== null) {
					return nearest;
				}

			}

			return null;

		};

		const isSeen = ([fromX, fromZ], [toX, toZ]) => {

			const steps = Math.ceil(Math.hypot(toX - fromX, toZ - fromZ) / TownMotion.SIGHT);

			for(let step = 1; step < steps; step++) {
				if(free(Math.round(fromX + (toX - fromX) * step / steps), Math.round(fromZ + (toZ - fromZ) * step / steps)) === false) {
					return false;
				}
			}

			return true;

		};

		const start = getNearest(from);
		const goal = getNearest(to);

		if(start === null || goal === null) {
			return null;
		}

		const costs = new Map([[key(...start), 0]]);
		const parents = new Map();
		const closed = new Set();
		const open = [[Math.hypot(start[0] - goal[0], start[1] - goal[1]), ...start]];

		while(open.length > 0) {

			let best = 0;

			for(let index = 1; index < open.length; index++) {
				if(open[index][0] < open[best][0]) {
					best = index;
				}
			}

			const [, x, z] = open.splice(best, 1)[0];
			const cell = key(x, z);

			if(closed.has(cell)) {
				continue;
			}

			closed.add(cell);

			if(x === goal[0] && z === goal[1]) {

				const cells = [[x, z]];

				while(parents.has(key(...cells[0]))) {
					cells.unshift(parents.get(key(...cells[0])));
				}

				// Seules les cases où le pas change de sens peuvent rester des coudes
				const corners = cells.filter((cell, index) => index === 0 || index === cells.length - 1 || cells[index + 1][0] - cell[0] !== cell[0] - cells[index - 1][0] || cells[index + 1][1] - cell[1] !== cell[1] - cells[index - 1][1]);
				const kept = [corners[0]];

				for(let corner = 0; corner < corners.length - 1; ) {

					let next = corners.length - 1;

					while(next > corner + 1 && isSeen(corners[corner], corners[next]) === false) {
						next--;
					}

					kept.push(corners[next]);
					corner = next;

				}

				return kept;

			}

			for(let stepX = -1; stepX <= 1; stepX++) {
				for(let stepZ = -1; stepZ <= 1; stepZ++) {

					if((stepX === 0 && stepZ === 0) || free(x + stepX, z + stepZ) === false) {
						continue;
					}

					const neighbor = key(x + stepX, z + stepZ);
					const cost = costs.get(cell) + Math.hypot(stepX, stepZ);

					if(cost < (costs.get(neighbor) ?? Infinity)) {
						costs.set(neighbor, cost);
						parents.set(neighbor, [x, z]);
						open.push([cost + Math.hypot(x + stepX - goal[0], z + stepZ - goal[1]), x + stepX, z + stepZ]);
					}

				}
			}

		}

		return null;

	}

	/**
	 * Les traites d'un véhicule dans l'exercice. `starts` sont les instants où commencent les mois où il sort, en secondes,
	 * `[from, to]` la fenêtre de son passage dans un de ces mois, `stops` les distances de son trajet où il s'arrête, celle
	 * de sa place de repos d'abord, et celle où il la retrouve à la fin.
	 *
	 * `isRound` dit ce qu'est un passage : toutes les traites à la suite, chacune au prorata de sa longueur, ou la seule
	 * traite suivante, le véhicule attendant alors à un arrêt le mois de sa prochaine sortie.
	 *
	 * `waits` sont les secondes qu'il passe arrêté avant chaque traite, rangées comme elles : une attente est l'écart
	 * entre deux traites, prise dans la même fenêtre, et chaque traite porte la sienne en `wait`. En aller et retour, les
	 * trajets se partagent ce qu'elles laissent ; en un aller par mois, la traite du mois part après la sienne.
	 *
	 * `paces` sont les allures des traites, rangées comme elles, en part de la vitesse de croisière : une marche arrière roule
	 * moins vite que le reste du passage, et chaque traite porte la sienne en `pace`, que lit `drive()`.
	 */
	static plan(starts, [from, to], stops, isRound, waits = stops.slice(1).map(() => 0), paces = stops.slice(1).map(() => 1)) {

		const legs = stops.slice(1).map((stop, index) => [stops[index], stop, waits[index], paces[index]]);
		const total = legs.reduce((sum, [legFrom, legTo, , pace]) => sum + Math.abs(legTo - legFrom) / pace, 0);
		const moving = to - from - legs.reduce((sum, [, , wait]) => sum + wait, 0);

		const trips = [];

		let next = 0;

		for(const start of starts) {

			if(isRound) {

				let time = start + from;

				for(const [legFrom, legTo, wait, pace] of legs) {

					const duration = moving * Math.abs(legTo - legFrom) / pace / total;

					time += wait;

					trips.push({ start: time, duration, from: legFrom, to: legTo, wait, pace });

					time += duration;

				}

			} else {

				const [legFrom, legTo, wait, pace] = legs[next];

				trips.push({ start: start + from + wait, duration: to - from - wait, from: legFrom, to: legTo, wait, pace });

				next = (next + 1) % legs.length;

			}

		}

		return trips;

	}

	/**
	 * La distance où se tient un véhicule sur son trajet à l'instant `time` : en route pendant une traite, sinon au bout
	 * de la dernière qu'il a faite, et à sa place de repos, au départ du trajet, tant qu'il n'en a fait aucune.
	 */
	static placeAt(trips, time) {

		let place = 0;

		for(const { start, duration, from, to } of trips) {

			if(start > time) {
				break;
			}

			place = from + (to - from) * TownMotion.ease((time - start) / duration, TownMotion.RAMP);

		}

		return place;

	}

	/**
	 * Les traites d'un véhicule du bourg rangées à son allure (FLX-02, 03). Celles qui s'enchainent sans attente et dans
	 * le même sens font une seule course : le véhicule y passe chaque raccord lancé, sans ralentir. Les courses d'un même
	 * passage tiennent la même vitesse de croisière, prise puis rendue en autant de secondes à chaque bout, la part `RAMP`
	 * de la plus courte des plus lancées, et se partagent le temps du passage selon leurs longueurs (`allures()` de la maquette).
	 *
	 * Un passage garde son départ, sa fin et ses attentes, que les gens lisent (`TownPeople.follow()`, `watch()`) ; un
	 * raccord se place à l'instant où le véhicule y passe. Chaque traite porte sa course en `run`, que lit `driveAt()`.
	 *
	 * Une course tient la vitesse de croisière du passage à l'allure de ses traites (`pace`) : deux traites d'allures
	 * différentes ne font pas une course, le véhicule s'arrête entre elles. Une course plus lente freine au même rythme
	 * que les plus lancées, dans la part `pace` de leurs secondes, sans y passer plus de la moitié de sa durée : une marche
	 * arrière courte au pas ne raccourcit pas le freinage des autres.
	 */
	static drive(trips) {

		const runs = [];

		for(const trip of trips) {

			const run = runs.at(-1);
			const last = run?.trips.at(-1);

			if(last !== undefined && trip.wait === 0 && Math.abs(last.start + last.duration - trip.start) < 1e-9 && Math.sign(trip.to - trip.from) === Math.sign(last.to - last.from) && trip.pace === last.pace) {
				run.trips.push(trip);
			} else {
				runs.push({ trips: [trip], isFirst: last === undefined || trip.start - trip.wait > last.start + last.duration + 1e-9 });
			}

		}

		const passages = [];

		for(const run of runs) {

			run.start = run.trips[0].start;
			run.duration = run.trips.at(-1).start + run.trips.at(-1).duration - run.start;
			run.length = run.trips.reduce((sum, { from, to }) => sum + Math.abs(to - from), 0);
			run.pace = run.trips[0].pace;

			if(run.isFirst) {
				passages.push([]);
			}

			passages.at(-1).push(run);

		}

		return passages.flatMap(passage => {

			const fastest = Math.max(...passage.map(({ pace }) => pace));
			const ramp = Math.min(TownMotion.RAMP * Math.min(...passage.filter(({ pace }) => pace === fastest).map(({ duration }) => duration)), ...passage.map(({ duration, pace }) => duration / pace / 2));
			const moving = passage.reduce((sum, { duration }) => sum + duration, 0);
			const speed = passage.reduce((sum, { length, pace }) => sum + length / pace, 0) / (moving - passage.reduce((sum, { pace }) => sum + pace * ramp, 0));

			let shift = 0;

			return passage.flatMap(run => {

				const start = run.start + shift;
				const braking = ramp * run.pace;
				const duration = run.length / (speed * run.pace) + braking;

				shift += duration - run.duration;

				let done = 0;

				return run.trips.map(trip => {

					const length = Math.abs(trip.to - trip.from);
					const enter = TownMotion.getTime(done / run.length, braking / duration);
					const leave = TownMotion.getTime((done + length) / run.length, braking / duration);

					done += length;

					return { ...trip, start: start + enter * duration, duration: (leave - enter) * duration, run: { start, duration, ramp: braking / duration, from: trip.from - Math.sign(trip.to - trip.from) * (done - length), length: run.length, sign: Math.sign(trip.to - trip.from) } };

				});

			});

		});

	}

	/**
	 * La part du temps où une course à l'allure de `ease()` a fait la part `share` de son chemin. Ses deux bouts se
	 * rendent tels quels : une traite seule dans sa course garde exactement les bornes que lui donne `plan()`.
	 */
	static getTime(share, ramp) {

		if(share <= 0 || share >= 1) {
			return Math.min(1, Math.max(0, share));
		}

		let [low, high] = [0, 1];

		for(let step = 0; step < 30; step++) {

			const middle = (low + high) / 2;

			if(TownMotion.ease(middle, ramp) < share) {
				low = middle;
			} else {
				high = middle;
			}

		}

		return (low + high) / 2;

	}

	/**
	 * La distance où se tient un véhicule du bourg à l'instant `time`, sur des traites rangées par `drive()` : comme
	 * `placeAt()`, mais à l'allure de sa course plutôt qu'à celle de chaque traite. Une traite finie rend son arrivée
	 * telle quelle, que la somme des longueurs de la course n'atteint qu'aux arrondis près.
	 */
	static driveAt(trips, time) {

		let place = 0;

		for(const { start, duration, to, run } of trips) {

			if(start > time) {
				break;
			}

			place = (time >= start + duration) ? to : run.from + run.sign * run.length * TownMotion.ease((time - run.start) / run.duration, run.ramp);

		}

		return place;

	}

}
