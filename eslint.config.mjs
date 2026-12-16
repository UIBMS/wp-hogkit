export default [
	{
		files: ['assets/admin/**/*.js'],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'script',
			globals: { window:'readonly', document:'readonly', wp:'readonly', URL:'readonly' }
		},
		rules: {
			'no-undef':'error',
			'no-unused-vars':'error',
			'no-unreachable':'error',
			'no-eval':'error',
			'no-implied-eval':'error',
			'eqeqeq':['error','always'],
			'no-prototype-builtins':'error'
		}
	}
];
