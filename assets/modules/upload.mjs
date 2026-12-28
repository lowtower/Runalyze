import Uppy from '@uppy/core';
import XHRUpload from '@uppy/xhr-upload';

export async function uploadFiles(files, { endpoint, csrfToken, allowedFileTypes, onRejected }) {
    const uppy = new Uppy({ restrictions: { allowedFileTypes } })
        .use(XHRUpload, { endpoint, allowedMetaFields: ['_token'], shouldRetry: () => false });
    uppy.setMeta({ _token: csrfToken });
    files.forEach(file => {
        try {
            uppy.addFile({ name: file.name, type: file.type, data: file });
        } catch (error) {
            onRejected(file.name, error.message);
        }
    });

    const { successful, failed } = await uppy.upload();
    uppy.destroy();

    return [...successful, ...failed].map(({ name, response, error }) => ({
        name,
        success: !error && response?.body?.success === true,
        error: response?.body?.error || error || '',
    }));
}
