class StructureWeather {

	/**
	 * La période de la page de la météo : le maximum et le minimum en courbes, la pluie en barres, une
	 * colonne par jour (L163, planche C). Sans axe ni marge, et `offset` posé, chaque point tombe au
	 * milieu de sa colonne, ce qui aligne le tracé sur la rangée des jours dessous et sur les modèles
	 * au-dessus, deux grilles HTML. Les chiffres se lisent sur les points plutôt que sur un axe.
	 *
	 * `data.relay` est le premier jour qu'ECMWF prend en relais, ou `null` : un trait sépare les deux
	 * parties.
	 */
	static createChart(target, data) {

		UtilChart.applyDefaults();

		// Les degrés au chiffre près, arrondis loin de zéro comme le `round()` des tuiles : `Math.round()`
		// rendrait -2 pour -2,5 là où le jour ouvert dit -3. Un jour sans millimètres n'a pas de barre.
		const round = value => Math.sign(value) * Math.round(Math.abs(value));

		data = {
			max: data.max.map(round),
			min: data.min.map(round),
			mm: data.mm.map(value => value ?? 0),
			relay: data.relay
		};

		// Le minimum prend la couleur de `.structure-weather-min`, où vit son réglage de contraste.
		const colors = {
			max: this.getColor(target, 'structure-weather-max'),
			min: this.getColor(target, 'structure-weather-min'),
			rain: this.getColor(target, 'structure-weather-period-rain'),
			border: this.getColor(target, 'structure-weather-period-relay')
		};

		const temperatures = data.max.concat(data.min);
		const low = Math.min(...temperatures);
		const high = Math.max(...temperatures);

		new Chart(target, {
			data: {
				labels: data.max.map((value, index) => index),
				datasets: [
					{
						type: 'line',
						data: data.max,
						yAxisID: 'temperature',
						borderColor: colors.max,
						backgroundColor: colors.max,
						pointRadius: 3,
						borderWidth: 2
					},
					{
						type: 'line',
						data: data.min,
						yAxisID: 'temperature',
						borderColor: colors.min,
						backgroundColor: colors.min,
						pointRadius: 3,
						borderWidth: 2
					},
					{
						type: 'bar',
						data: data.mm,
						yAxisID: 'rain',
						backgroundColor: colors.rain,
						borderRadius: 3,
						barPercentage: 0.5,
						categoryPercentage: 1
					}
				]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				animation: {
					duration: 0
				},
				layout: {
					padding: 0
				},
				events: [],
				scales: {
					x: {
						display: false,
						offset: true
					},
					// Le tracé des températures occupe le haut, la place des chiffres réservée au-dessus et
					// au-dessous ; les barres de la pluie montent du bas, 20 mm à pleine hauteur, comme la
					// planche.
					temperature: {
						display: false,
						min: low - (high - low) * 0.6 - 2,
						max: high + (high - low) * 0.25 + 2
					},
					rain: {
						display: false,
						min: 0,
						max: Math.max(20, ...data.mm) * 2.5
					}
				},
				plugins: {
					legend: {
						display: false
					},
					tooltip: {
						enabled: false
					}
				}
			},
			plugins: [{
				id: 'structureWeather',
				afterDatasetsDraw: chart => this.drawValues(chart, data, colors)
			}]
		});

	}

	static drawValues(chart, data, colors) {

		const context = chart.ctx;
		const font = Chart.defaults.font;

		context.save();
		context.font = '500 ' + font.size + 'px ' + font.family;
		context.textAlign = 'center';

		[[0, 'max', -8, 'bottom'], [1, 'min', 8, 'top']].forEach(([dataset, key, shift, baseline]) => {

			context.fillStyle = colors[key];
			context.textBaseline = baseline;

			chart.getDatasetMeta(dataset).data.forEach((point, index) => {
				context.fillText(data[key][index] + '°', point.x, point.y + shift);
			});

		});

		if(data.relay !== null) {

			const points = chart.getDatasetMeta(0).data;
			const x = (points[data.relay - 1].x + points[data.relay].x) / 2;

			context.strokeStyle = colors.border;
			context.setLineDash([4, 4]);
			context.beginPath();
			context.moveTo(x, chart.chartArea.top);
			context.lineTo(x, chart.chartArea.bottom);
			context.stroke();

		}

		context.restore();

	}

	/**
	 * La couleur qu'une classe de `weather.css` donne au texte, que le canvas ne sait pas lire dans la
	 * feuille : une pastille éphémère la résout.
	 */
	static getColor(target, className) {

		const span = document.createElement('span');
		span.className = className;
		target.parentElement.append(span);

		const color = getComputedStyle(span).color;
		span.remove();

		return color;

	}

}
