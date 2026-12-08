/**
 * Runs after the test framework is installed (see "setupFilesAfterEnv" in package.json), so `expect` exists
 * when React Native Testing Library loads its matchers.
 *
 * RNTL waits 1 s by default in waitFor/findBy*. On a cold Jest cache (fresh clone, CI) the first render of each
 * screen suite can take longer, which made ~30 tests time out. 5 s removes those false failures.
 */
import { configure } from '@testing-library/react-native';

configure({ asyncUtilTimeout: 5000 });
