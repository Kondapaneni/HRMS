import assert from 'node:assert/strict';
import { ESLint } from 'eslint';

const lint = new ESLint();
const cases = [
  {
    code: "import { Button } from './button'; export const View = () => <Button />;",
    expected: [],
  },
  {
    code: "import { motion } from 'framer-motion'; export const View = () => <motion.div />;",
    expected: [],
  },
  {
    code: "export const View = () => <><div /><my-element /></>;",
    expected: [],
  },
  {
    code: "export const View = () => <Missing />;",
    expected: ['karyahr/jsx-component-references'],
  },
  {
    code: "export const View = () => <missingNamespace.Widget />;",
    expected: ['karyahr/jsx-component-references'],
  },
  {
    code: "import { Unused } from './button'; export const View = () => <div />;",
    expected: ['no-unused-vars'],
  },
  {
    code: "export const View = () => <div>{unknownVariable}</div>;",
    expected: ['no-undef'],
  },
  {
    code: "export const View = ({ Component }) => <Component />;",
    expected: [],
  },
];
for (const [index, { code, expected }] of cases.entries()) {
  const [result] = await lint.lintText(code, { filePath: 'src/phase09-lint-rule-probe.jsx' });
  const actual = result.messages.map(message => message.ruleId);
  assert.deepEqual(actual, expected, 'JSX lint regression case ' + (index + 1));
}
console.log('Phase 09 JSX lint regression: ' + cases.length + ' passed');
