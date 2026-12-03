import SafeEmailPreview from './SafeEmailPreview';
import React from 'react';
import templateHtml from '../../../../backend/src/Templates/welcome_email.html?raw';

const WelcomeEmailTemplate = () => {
  const htmlContent = templateHtml
    .replace(/\{\{firstName\}\}/g, '[Employee First Name]')
    .replace(/\{\{email\}\}/g, '[Employee Email]')
    .replace(/\{\{invitationLink\}\}/g, '#')
    .replace(/\{\{currentYear\}\}/g, new Date().getFullYear());

  return <SafeEmailPreview html={htmlContent} />;
};

export default WelcomeEmailTemplate;
