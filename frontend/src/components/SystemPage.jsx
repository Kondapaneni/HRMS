import AuthLayout from './AuthLayout';
import SystemNotice from './SystemNotice';

export default function SystemPage(props) {
  return <AuthLayout system><SystemNotice {...props} /></AuthLayout>;
}
