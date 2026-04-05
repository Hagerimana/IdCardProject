(() => {
    const dataset = window.locationDataset || {};
    const districtDataset = window.districtDataset || {};
    const csrfToken = (window.appSecurity && window.appSecurity.csrfToken) || '';

    const provinceSelect = document.querySelector('[data-province-select]');
    const communeSelect = document.querySelector('[data-commune-select]');
    const districtSelect = document.querySelector('[data-district-select]');

    const buildDistricts = (selectedProvince, selectedCommune, selectedDistrict) => {
        if (!districtSelect) {
            return;
        }

        districtSelect.innerHTML = '<option value="">Choose a district / quarter</option>';

        const options = (districtDataset[selectedProvince] && districtDataset[selectedProvince][selectedCommune]) || [];
        if (!selectedProvince || !selectedCommune || options.length === 0) {
            districtSelect.disabled = true;
            return;
        }

        options.forEach((district) => {
            const option = document.createElement('option');
            option.value = district;
            option.textContent = district;
            if ((selectedDistrict || '') === district) {
                option.selected = true;
            }
            districtSelect.appendChild(option);
        });

        districtSelect.disabled = false;
    };

    const buildCommunes = (selectedProvince, selectedCommune, selectedDistrict) => {
        if (!provinceSelect || !communeSelect) {
            return;
        }

        communeSelect.innerHTML = '<option value="">Choose a commune</option>';

        const communes = dataset[selectedProvince] || [];
        if (!selectedProvince || communes.length === 0) {
            communeSelect.disabled = true;
            buildDistricts('', '', '');
            return;
        }

        communes.forEach((commune) => {
            const option = document.createElement('option');
            option.value = commune;
            option.textContent = commune;
            if ((selectedCommune || '') === commune) {
                option.selected = true;
            }
            communeSelect.appendChild(option);
        });

        communeSelect.disabled = false;
        buildDistricts(selectedProvince, selectedCommune || '', selectedDistrict || '');
    };

    if (provinceSelect && communeSelect) {
        const initialProvince = provinceSelect.value || '';
        const initialCommune = communeSelect.dataset.selected || '';
        const initialDistrict = districtSelect ? districtSelect.dataset.selected || '' : '';

        buildCommunes(initialProvince, initialCommune, initialDistrict);

        provinceSelect.addEventListener('change', (event) => {
            buildCommunes(event.target.value || '', '', '');
        });

        communeSelect.addEventListener('change', (event) => {
            buildDistricts(provinceSelect.value || '', event.target.value || '', '');
        });
    }

    const photoInput = document.querySelector('[data-photo-input]');
    const photoPreview = document.querySelector('[data-photo-preview]');
    const photoEditButton = document.querySelector('[data-photo-edit]');
    const photoResetButton = document.querySelector('[data-photo-reset]');
    const photoStatus = document.querySelector('[data-photo-status]');
    const photoCroppedInput = document.querySelector('[data-photo-cropped-data]');

    const photoEditorModal = document.querySelector('[data-photo-editor-modal]');
    const photoEditorStage = document.querySelector('[data-photo-editor-stage]');
    const photoEditorCanvas = document.querySelector('[data-photo-editor-canvas]');
    const photoCropBox = document.querySelector('[data-photo-crop-box]');
    const photoCropShape = document.querySelector('[data-photo-crop-shape]');
    const photoCropHandles = Array.from(document.querySelectorAll('[data-photo-crop-handle]'));
    const photoEditorClose = document.querySelector('[data-photo-editor-close]');
    const photoEditorApply = document.querySelector('[data-photo-editor-apply]');
    const photoRotateLeft = document.querySelector('[data-photo-rotate-left]');
    const photoRotateRight = document.querySelector('[data-photo-rotate-right]');
    const photoEditorReset = document.querySelector('[data-photo-editor-reset]');

    let selectedPhotoFile = null;
    let previewUrl = null;
    let editorImage = null;
    let editorImageUrl = null;
    let rotationDeg = 0;

    const cropState = {
        aspect: 4 / 5,
        x: 0,
        y: 0,
        width: 0,
        height: 0,
    };

    const dragState = {
        active: false,
        mode: '',
        handle: '',
        startX: 0,
        startY: 0,
        startCrop: null,
    };

    const setPhotoStatus = (message) => {
        if (photoStatus) {
            photoStatus.textContent = message;
        }
    };

    const setPhotoButtons = (enabled) => {
        if (photoEditButton) {
            photoEditButton.disabled = !enabled;
        }
        if (photoResetButton) {
            photoResetButton.disabled = !enabled;
        }
    };

    const clearPreviewUrl = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
    };

    const showPhotoPreview = (file) => {
        if (!photoPreview || !file) {
            return;
        }

        clearPreviewUrl();
        previewUrl = URL.createObjectURL(file);
        photoPreview.innerHTML = `<img src="${previewUrl}" alt="Citizen preview photo">`;
    };

    const resetPhotoPreview = () => {
        if (!photoPreview) {
            return;
        }

        clearPreviewUrl();
        photoPreview.innerHTML = '<span>Your selected passport-style photo will appear here.</span>';
    };

    const assignInputFile = (file) => {
        if (!photoInput || !file) {
            return false;
        }

        try {
            const transfer = new DataTransfer();
            transfer.items.add(file);
            photoInput.files = transfer.files;
            return true;
        } catch (error) {
            return false;
        }
    };

    const getStageRect = () => {
        if (!photoEditorStage) {
            return null;
        }
        return photoEditorStage.getBoundingClientRect();
    };

    const clampCrop = () => {
        const stageRect = getStageRect();
        if (!stageRect) {
            return;
        }

        const maxX = Math.max(0, stageRect.width - cropState.width);
        const maxY = Math.max(0, stageRect.height - cropState.height);
        cropState.x = Math.max(0, Math.min(maxX, cropState.x));
        cropState.y = Math.max(0, Math.min(maxY, cropState.y));
    };

    const updateCropBoxUI = () => {
        if (!photoCropBox) {
            return;
        }

        clampCrop();
        photoCropBox.style.left = `${cropState.x}px`;
        photoCropBox.style.top = `${cropState.y}px`;
        photoCropBox.style.width = `${cropState.width}px`;
        photoCropBox.style.height = `${cropState.height}px`;
        photoCropBox.classList.toggle('is-square', Math.abs(cropState.aspect - 1) < 0.001);
        photoCropBox.classList.toggle('is-passport', Math.abs(cropState.aspect - 0.8) < 0.001);
    };

    const initCropBox = (preserveCenter) => {
        const stageRect = getStageRect();
        if (!stageRect || !photoCropBox) {
            return;
        }

        const centerX = preserveCenter ? cropState.x + cropState.width / 2 : stageRect.width / 2;
        const centerY = preserveCenter ? cropState.y + cropState.height / 2 : stageRect.height / 2;

        let width = Math.round(stageRect.width * 0.64);
        let height = Math.round(width / cropState.aspect);

        const maxHeight = Math.round(stageRect.height * 0.84);
        if (height > maxHeight) {
            height = maxHeight;
            width = Math.round(height * cropState.aspect);
        }

        cropState.width = Math.max(120, width);
        cropState.height = Math.max(120 / cropState.aspect, height);
        cropState.x = Math.round(centerX - cropState.width / 2);
        cropState.y = Math.round(centerY - cropState.height / 2);

        updateCropBoxUI();
    };

    const syncCanvasSize = () => {
        if (!photoEditorCanvas) {
            return;
        }

        const rect = photoEditorCanvas.getBoundingClientRect();
        const dpr = window.devicePixelRatio || 1;
        const width = Math.max(1, Math.round(rect.width * dpr));
        const height = Math.max(1, Math.round(rect.height * dpr));

        if (photoEditorCanvas.width !== width || photoEditorCanvas.height !== height) {
            photoEditorCanvas.width = width;
            photoEditorCanvas.height = height;
        }
    };

    const drawEditorImage = () => {
        if (!photoEditorCanvas || !editorImage) {
            return;
        }

        syncCanvasSize();

        const context = photoEditorCanvas.getContext('2d');
        if (!context) {
            return;
        }

        const canvasWidth = photoEditorCanvas.width;
        const canvasHeight = photoEditorCanvas.height;

        context.clearRect(0, 0, canvasWidth, canvasHeight);
        context.fillStyle = '#dbe7e6';
        context.fillRect(0, 0, canvasWidth, canvasHeight);

        const normalized = ((rotationDeg % 360) + 360) % 360;
        const quarterTurns = Math.round(normalized / 90) % 4;
        const swap = quarterTurns % 2 !== 0;

        const basisW = swap ? editorImage.height : editorImage.width;
        const basisH = swap ? editorImage.width : editorImage.height;
        const scale = Math.max(canvasWidth / basisW, canvasHeight / basisH);

        const drawW = editorImage.width * scale;
        const drawH = editorImage.height * scale;

        context.save();
        context.translate(canvasWidth / 2, canvasHeight / 2);
        context.rotate((rotationDeg * Math.PI) / 180);
        context.drawImage(editorImage, -drawW / 2, -drawH / 2, drawW, drawH);
        context.restore();
    };

    const setEditorOpen = (open) => {
        if (!photoEditorModal) {
            return;
        }

        photoEditorModal.hidden = !open;
        document.body.classList.toggle('is-photo-editor-open', open);
    };

    const closeEditor = () => {
        setEditorOpen(false);

        if (editorImageUrl) {
            URL.revokeObjectURL(editorImageUrl);
            editorImageUrl = null;
        }

        editorImage = null;
        dragState.active = false;
    };
    const openEditor = (file) => {
        if (!photoEditorModal || !photoEditorCanvas || !photoEditorStage || !photoCropBox || !file) {
            setPhotoStatus('Photo editor is not available on this page right now.');
            return;
        }

        if (!file.type || !file.type.startsWith('image/')) {
            setPhotoStatus('The selected file must be an image.');
            return;
        }

        if (editorImageUrl) {
            URL.revokeObjectURL(editorImageUrl);
            editorImageUrl = null;
        }

        editorImageUrl = URL.createObjectURL(file);
        const image = new Image();

        image.onload = () => {
            editorImage = image;
            rotationDeg = 0;
            cropState.aspect = photoCropShape && photoCropShape.value === 'square' ? 1 : 4 / 5;

            setEditorOpen(true);
            requestAnimationFrame(() => {
                drawEditorImage();
                initCropBox(false);
            });
        };

        image.onerror = () => {
            setPhotoStatus('Unable to open this image for editing.');
        };

        image.src = editorImageUrl;
    };

    const getPoint = (event) => {
        if (event.touches && event.touches.length > 0) {
            return {
                x: event.touches[0].clientX,
                y: event.touches[0].clientY,
            };
        }

        if (event.changedTouches && event.changedTouches.length > 0) {
            return {
                x: event.changedTouches[0].clientX,
                y: event.changedTouches[0].clientY,
            };
        }

        return {
            x: event.clientX,
            y: event.clientY,
        };
    };

    const beginDrag = (event) => {
        if (!editorImage || !photoCropBox) {
            return;
        }

        if (event.target.closest('[data-photo-crop-handle]')) {
            return;
        }

        const p = getPoint(event);
        dragState.active = true;
        dragState.mode = 'move';
        dragState.handle = '';
        dragState.startX = p.x;
        dragState.startY = p.y;
        dragState.startCrop = {
            x: cropState.x,
            y: cropState.y,
            width: cropState.width,
            height: cropState.height,
        };

        event.preventDefault();
    };

    const beginResize = (event, handle) => {
        if (!editorImage || !photoEditorStage) {
            return;
        }

        const p = getPoint(event);
        dragState.active = true;
        dragState.mode = 'resize';
        dragState.handle = handle;
        dragState.startX = p.x;
        dragState.startY = p.y;
        dragState.startCrop = {
            x: cropState.x,
            y: cropState.y,
            width: cropState.width,
            height: cropState.height,
        };

        event.preventDefault();
        event.stopPropagation();
    };

    const resizeFromHandle = (dx, dy) => {
        const start = dragState.startCrop;
        const stageRect = getStageRect();
        if (!start || !stageRect) {
            return;
        }

        const minWidth = 120;
        const aspect = cropState.aspect;

        const anchorByHandle = {
            se: { x: start.x, y: start.y },
            nw: { x: start.x + start.width, y: start.y + start.height },
            ne: { x: start.x, y: start.y + start.height },
            sw: { x: start.x + start.width, y: start.y },
        };

        const anchor = anchorByHandle[dragState.handle];
        if (!anchor) {
            return;
        }

        let widthFromX = start.width;
        let widthFromY = start.width;

        if (dragState.handle === 'se') {
            widthFromX = start.width + dx;
            widthFromY = start.width + dy * aspect;
        } else if (dragState.handle === 'nw') {
            widthFromX = start.width - dx;
            widthFromY = start.width - dy * aspect;
        } else if (dragState.handle === 'ne') {
            widthFromX = start.width + dx;
            widthFromY = start.width - dy * aspect;
        } else if (dragState.handle === 'sw') {
            widthFromX = start.width - dx;
            widthFromY = start.width + dy * aspect;
        }

        let width = Math.abs(widthFromX - start.width) >= Math.abs(widthFromY - start.width) ? widthFromX : widthFromY;
        let maxWidth = stageRect.width;

        if (dragState.handle === 'se') {
            maxWidth = Math.min(stageRect.width - anchor.x, (stageRect.height - anchor.y) * aspect);
        } else if (dragState.handle === 'nw') {
            maxWidth = Math.min(anchor.x, anchor.y * aspect);
        } else if (dragState.handle === 'ne') {
            maxWidth = Math.min(stageRect.width - anchor.x, anchor.y * aspect);
        } else if (dragState.handle === 'sw') {
            maxWidth = Math.min(anchor.x, (stageRect.height - anchor.y) * aspect);
        }

        width = Math.max(minWidth, Math.min(maxWidth, width));
        const height = width / aspect;

        if (dragState.handle === 'se') {
            cropState.x = anchor.x;
            cropState.y = anchor.y;
        } else if (dragState.handle === 'nw') {
            cropState.x = anchor.x - width;
            cropState.y = anchor.y - height;
        } else if (dragState.handle === 'ne') {
            cropState.x = anchor.x;
            cropState.y = anchor.y - height;
        } else if (dragState.handle === 'sw') {
            cropState.x = anchor.x - width;
            cropState.y = anchor.y;
        }

        cropState.width = width;
        cropState.height = height;
        updateCropBoxUI();
    };

    const moveCrop = (dx, dy) => {
        const start = dragState.startCrop;
        if (!start) {
            return;
        }

        cropState.x = start.x + dx;
        cropState.y = start.y + dy;
        cropState.width = start.width;
        cropState.height = start.height;
        updateCropBoxUI();
    };

    const onPointerMove = (event) => {
        if (!dragState.active) {
            return;
        }

        const p = getPoint(event);
        const dx = p.x - dragState.startX;
        const dy = p.y - dragState.startY;

        if (dragState.mode === 'move') {
            moveCrop(dx, dy);
        } else if (dragState.mode === 'resize') {
            resizeFromHandle(dx, dy);
        }

        event.preventDefault();
    };

    const stopPointer = () => {
        dragState.active = false;
        dragState.mode = '';
        dragState.handle = '';
        dragState.startCrop = null;
    };

    if (photoInput && photoPreview) {
        photoInput.addEventListener('change', (event) => {
            const file = event.target.files && event.target.files[0] ? event.target.files[0] : null;

            if (!file) {
                selectedPhotoFile = null;
                if (photoCroppedInput) {
                    photoCroppedInput.value = '';
                }
                resetPhotoPreview();
                setPhotoButtons(false);

    if (photoInput && photoInput.files && photoInput.files[0]) {
        selectedPhotoFile = photoInput.files[0];
        showPhotoPreview(selectedPhotoFile);
        setPhotoButtons(true);
    }
                setPhotoStatus('Use a clear portrait photo in JPG, PNG, GIF, or WEBP format.');
                return;
            }

            selectedPhotoFile = file;
            if (photoCroppedInput) {
                photoCroppedInput.value = '';
            }
            showPhotoPreview(file);
            setPhotoButtons(true);
            setPhotoStatus('Photo loaded. Click Edit Photo to crop.');
        });
    }

    if (photoResetButton) {
        photoResetButton.addEventListener('click', () => {
            selectedPhotoFile = null;
            if (photoInput) {
                photoInput.value = '';
            }
            if (photoCroppedInput) {
                photoCroppedInput.value = '';
            }
            resetPhotoPreview();
            setPhotoButtons(false);

    if (photoInput && photoInput.files && photoInput.files[0]) {
        selectedPhotoFile = photoInput.files[0];
        showPhotoPreview(selectedPhotoFile);
        setPhotoButtons(true);
    }
            setPhotoStatus('Photo removed. Select a new image to continue.');
        });
    }
    if (photoEditButton) {
        photoEditButton.addEventListener('click', () => {
            const file = selectedPhotoFile || (photoInput && photoInput.files ? photoInput.files[0] : null);
            if (!file) {
                setPhotoStatus('Select a photo first, then click Edit Photo.');
                return;
            }

            openEditor(file);
        });
    }

    if (photoEditorClose) {
        photoEditorClose.addEventListener('click', closeEditor);
    }

    if (photoEditorModal) {
        photoEditorModal.addEventListener('click', (event) => {
            if (event.target === photoEditorModal) {
                closeEditor();
            }
        });
    }

    if (photoCropShape) {
        photoCropShape.addEventListener('change', () => {
            cropState.aspect = photoCropShape.value === 'square' ? 1 : 4 / 5;
            initCropBox(true);
        });
    }

    if (photoRotateLeft) {
        photoRotateLeft.addEventListener('click', () => {
            if (!editorImage) {
                return;
            }
            rotationDeg -= 90;
            drawEditorImage();
        });
    }

    if (photoRotateRight) {
        photoRotateRight.addEventListener('click', () => {
            if (!editorImage) {
                return;
            }
            rotationDeg += 90;
            drawEditorImage();
        });
    }

    if (photoEditorReset) {
        photoEditorReset.addEventListener('click', () => {
            if (!editorImage) {
                return;
            }
            rotationDeg = 0;
            cropState.aspect = photoCropShape && photoCropShape.value === 'square' ? 1 : 4 / 5;
            drawEditorImage();
            initCropBox(false);
        });
    }

    if (photoCropBox) {
        photoCropBox.addEventListener('mousedown', beginDrag);
        photoCropBox.addEventListener('touchstart', beginDrag, { passive: false });
    }

    photoCropHandles.forEach((handleNode) => {
        const handle = handleNode.dataset.photoCropHandle || '';
        handleNode.addEventListener('mousedown', (event) => beginResize(event, handle));
        handleNode.addEventListener('touchstart', (event) => beginResize(event, handle), { passive: false });
    });

    document.addEventListener('mousemove', onPointerMove);
    document.addEventListener('touchmove', onPointerMove, { passive: false });
    document.addEventListener('mouseup', stopPointer);
    document.addEventListener('touchend', stopPointer);
    document.addEventListener('touchcancel', stopPointer);

    if (photoEditorApply) {
        photoEditorApply.addEventListener('click', () => {
            if (!photoEditorCanvas || !selectedPhotoFile) {
                return;
            }

            const canvasRect = photoEditorCanvas.getBoundingClientRect();
            if (!canvasRect.width || !canvasRect.height) {
                setPhotoStatus('Unable to apply crop right now.');
                return;
            }

            const scaleX = photoEditorCanvas.width / canvasRect.width;
            const scaleY = photoEditorCanvas.height / canvasRect.height;

            const cropX = Math.max(0, Math.round(cropState.x * scaleX));
            const cropY = Math.max(0, Math.round(cropState.y * scaleY));
            const cropW = Math.max(1, Math.round(cropState.width * scaleX));
            const cropH = Math.max(1, Math.round(cropState.height * scaleY));

            const outputCanvas = document.createElement('canvas');
            const outputHeight = 600;
            const outputWidth = Math.max(320, Math.round(outputHeight * cropState.aspect));
            outputCanvas.width = outputWidth;
            outputCanvas.height = outputHeight;

            const out = outputCanvas.getContext('2d');
            if (!out) {
                setPhotoStatus('Unable to apply crop right now.');
                return;
            }

            out.drawImage(photoEditorCanvas, cropX, cropY, cropW, cropH, 0, 0, outputWidth, outputHeight);

            outputCanvas.toBlob(
                (blob) => {
                    if (!blob) {
                        setPhotoStatus('Unable to apply crop right now.');
                        return;
                    }

                    const sourceName = selectedPhotoFile.name || 'citizen-photo';
                    const baseName = sourceName.replace(/\.[^.]+$/, '');
                    const editedFile = new File([blob], `${baseName}-cropped.jpg`, {
                        type: 'image/jpeg',
                        lastModified: Date.now(),
                    });

                    selectedPhotoFile = editedFile;
                    showPhotoPreview(editedFile);

                    const assigned = assignInputFile(editedFile);
                    if (!assigned && photoCroppedInput) {
                        photoCroppedInput.value = outputCanvas.toDataURL('image/jpeg', 0.92);
                    }

                    setPhotoButtons(true);
                    setPhotoStatus('Cropped photo applied.');
                    closeEditor();
                },
                'image/jpeg',
                0.92
            );
        });
    }

    window.addEventListener('resize', () => {
        if (photoEditorModal && !photoEditorModal.hidden && editorImage) {
            drawEditorImage();
            initCropBox(true);
        }
    });

    setPhotoButtons(false);

    if (photoInput && photoInput.files && photoInput.files[0]) {
        selectedPhotoFile = photoInput.files[0];
        showPhotoPreview(selectedPhotoFile);
        setPhotoButtons(true);
    }
    document.querySelectorAll('[data-parent-lookup]').forEach((button) => {
        button.addEventListener('click', () => {
            const role = button.dataset.parentLookup;
            const wrapper = document.querySelector(`[data-parent-wrapper="${role}"]`);
            if (!wrapper) {
                return;
            }

            const cardField = wrapper.querySelector('[data-parent-card]');
            const nameField = wrapper.querySelector('[data-parent-name]');
            const note = wrapper.querySelector('[data-parent-note]');
            const expectedGender = button.dataset.expectedGender;
            const lookupUrl = button.dataset.lookupUrl;

            if (!cardField || !nameField || !note || !lookupUrl) {
                return;
            }

            const cardNumber = (cardField.value || '').trim();
            if (!cardNumber) {
                note.textContent = 'Enter the parent card number first.';
                note.className = 'status-note is-warning';
                nameField.readOnly = false;
                nameField.value = '';
                return;
            }

            note.textContent = 'Checking the citizen database...';
            note.className = 'status-note';

            fetch(lookupUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                },
                body: new URLSearchParams({
                    card_number: cardNumber,
                    expected_gender: expectedGender,
                    csrf_token: csrfToken,
                }),
            })
                .then((response) => response.json())
                .then((payload) => {
                    note.textContent = payload.message || '';
                    note.className = `status-note ${payload.type ? `is-${payload.type}` : ''}`;

                    if (payload.status === 'found') {
                        nameField.value = payload.full_name;
                        nameField.readOnly = true;
                    } else {
                        nameField.readOnly = false;
                        if (!nameField.value || nameField.readOnly) {
                            nameField.value = '';
                        }
                        nameField.focus();
                    }
                })
                .catch(() => {
                    note.textContent = 'Unable to validate the parent card right now.';
                    note.className = 'status-note is-error';
                    nameField.readOnly = false;
                });
        });
    });

    const exportButtons = document.querySelectorAll('[data-export-format]');
    const downloadUri = (uri, filename) => {
        const link = document.createElement('a');
        link.href = uri;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
    };
    exportButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const format = button.dataset.exportFormat;
            const svgUrl = button.dataset.svgUrl;
            const filenameBase = button.dataset.filenameBase || 'national-id-card';

            if (!svgUrl || !format) {
                return;
            }

            button.disabled = true;
            button.textContent = `Preparing ${format.toUpperCase()}...`;

            fetch(svgUrl)
                .then((response) => response.text())
                .then((svgText) => {
                    const blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
                    const objectUrl = URL.createObjectURL(blob);
                    const image = new Image();

                    image.onload = () => {
                        const canvas = document.createElement('canvas');
                        canvas.width = image.width || 980;
                        canvas.height = image.height || 620;
                        const context = canvas.getContext('2d');
                        context.fillStyle = '#ffffff';
                        context.fillRect(0, 0, canvas.width, canvas.height);
                        context.drawImage(image, 0, 0);

                        const mime = format === 'jpg' ? 'image/jpeg' : 'image/png';
                        const quality = format === 'jpg' ? 0.92 : 1;
                        downloadUri(canvas.toDataURL(mime, quality), `${filenameBase}.${format}`);
                        URL.revokeObjectURL(objectUrl);

                        button.disabled = false;
                        button.textContent = format === 'jpg' ? 'Download JPG' : 'Download PNG';
                    };

                    image.onerror = () => {
                        URL.revokeObjectURL(objectUrl);
                        window.alert('Unable to generate that file format in this browser.');
                        button.disabled = false;
                        button.textContent = format === 'jpg' ? 'Download JPG' : 'Download PNG';
                    };

                    image.src = objectUrl;
                })
                .catch(() => {
                    window.alert('Unable to generate that file format in this browser.');
                    button.disabled = false;
                    button.textContent = format === 'jpg' ? 'Download JPG' : 'Download PNG';
                });
        });
    });
})();





