import api from '../api/axios';
import toast from 'react-hot-toast';
const extensions = {
  'application/pdf': 'pdf',
  'application/msword': 'doc',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
};

export async function downloadResume(id, { application = false, admin = false, name = 'resume' } = {}) {
  try {
    const path = application ? '/' + (admin ? 'admin' : 'candidate') + '/applications/' + encodeURIComponent(id) + '/resume' : '/candidate/resumes/' + encodeURIComponent(id);
    const { data } = await api.get(path, { responseType: 'blob' });
    const ext = extensions[data?.type];
    if (!(data instanceof Blob) || !ext || !data.size || data.size > 5 * 1024 * 1024) throw new Error('Invalid resume');
    const stem = String(name).replace(/\.[^.]+$/, '').replace(/[^A-Za-z0-9._ -]/g, '_').slice(0, 140) || 'resume';
    const url = URL.createObjectURL(data);
    const link = document.createElement('a');
    link.href = url;
    link.download = stem + '.' + ext;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch {
    toast.error('Unable to download resume.');
  }
}
