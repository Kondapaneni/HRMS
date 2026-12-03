import React, { useMemo } from 'react';

// Display only inert email markup in a sandbox with no scripts, forms, network or parent access.
export default function SafeEmailPreview({ html }) {
  const srcDoc = useMemo(() => {
    const document = new DOMParser().parseFromString(String(html || ''), 'text/html');
    document.querySelectorAll('script,iframe,object,embed,link,meta,base,form,svg,math,input,button,video,audio,source').forEach(node=>node.remove());
    for (const node of document.querySelectorAll('*')) {
      for (const attr of [...node.attributes]) {
        const name=attr.name.toLowerCase();
        if (name.startsWith('on') || ['href','src','srcset','action','formaction','poster','background','ping','target','srcdoc','xlink:href'].includes(name)) node.removeAttribute(attr.name);
      }
    }
    const meta=document.createElement('meta');
    meta.httpEquiv='Content-Security-Policy';
    meta.content="default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'";
    document.head.prepend(meta);
    return '<!doctype html>'+document.documentElement.outerHTML;
  }, [html]);
  return <iframe title="Email template preview" sandbox="" referrerPolicy="no-referrer" srcDoc={srcDoc} className="email-template-preview w-full border-0 bg-white rounded-lg" style={{ minHeight: 960 }} />;
}
