( function () {
	const el = window.wp.element.createElement;

	const gateway = {
		id: 'paysuite',

		Fields() {
			return el(
				'p',
				null,
				window.paysuiteGiveWP.message
			);
		},
	};

	window.givewp.gateways.register( gateway );
} )();