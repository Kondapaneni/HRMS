import api from '../api/axios';
import toast from 'react-hot-toast';

export async function downloadJobDescription(id, admin = false) {
  try {
    const { data } = await api.get('/' + (admin ? 'admin' : 'candidate') + '/jobs/' + encodeURIComponent(id) + '/description', { responseType: 'blob' });
    if (!(data instanceof Blob) || data.type !== 'application/pdf' || data.size === 0 || data.size > 5 * 1024 * 1024) throw new Error('Invalid document');
    const url = URL.createObjectURL(data);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'job-description.pdf';
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch {
    toast.error('Unable to download job description.');
  }
}
