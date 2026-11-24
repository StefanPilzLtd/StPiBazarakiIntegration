export default [{
    files: ['src/Resources/app/administration/src/**/*.js'],
    languageOptions: { ecmaVersion: 'latest', sourceType: 'module', globals: { Shopware: 'readonly', window: 'readonly', document: 'readonly', URL: 'readonly', Blob: 'readonly' } },
    rules: { 'no-undef': 'error', 'no-unused-vars': 'error', 'no-eval': 'error', 'no-new-func': 'error', 'no-implied-eval': 'error', eqeqeq: 'error' },
}];
