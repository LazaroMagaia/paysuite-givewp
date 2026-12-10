( function () {
	const el = window.wp.element.createElement;

	const gateway = {
		id: 'paysuite',

		Fields() {
			return el(
				'p',
				null,
				'Vai ser redirecionado para o PaySuite para concluir o pagamento.'
			);
		},
	};

	window.givewp.gateways.register( gateway );
} )();