// ESLint's core JavaScript rules do not treat JSX tag names as references.
// Track component identifiers without disabling no-unused-vars or no-undef.
export default {
  meta: {
    type: 'problem',
    schema: [],
    messages: { undefinedComponent: 'JSX component "{{name}}" is not defined.' },
  },
  create(context) {
    const sourceCode = context.sourceCode;
    return {
      JSXOpeningElement(node) {
        let tag = node.name;
        const member = tag.type === 'JSXMemberExpression';
        while (tag.type === 'JSXMemberExpression') tag = tag.object;
        if (tag.type !== 'JSXIdentifier' || tag.name === 'this') return;
        // Intrinsic DOM/custom tags are strings. Member tags (motion.div) use JS bindings.
        if (!member && (/^[a-z]/u.test(tag.name) || tag.name.includes('-'))) return;
        if (!sourceCode.markVariableAsUsed(tag.name, node)) {
          context.report({ node: tag, messageId: 'undefinedComponent', data: { name: tag.name } });
        }
      },
    };
  },
};
