#!/usr/bin/env bash
set -euo pipefail

mkdir -p data/srtm

# The SRTM4 tiles read by GeoTiffTest. Their archives are committed, the download is the fallback.
for file in srtm_22_04 srtm_36_02 srtm_38_03 srtm_40_17 srtm_67_19; do
    tif="data/srtm/${file}.tif"
    zip="data/srtm/${file}.zip"

    [[ -f "$tif" ]] && continue

    if [[ ! -f "$zip" ]]; then
        if ! wget --tries=3 --waitretry=5 --progress=bar:force -O "${zip}.download" \
            "https://srtm.csi.cgiar.org/wp-content/uploads/files/srtm_5x5/TIFF/${file}.zip"; then
            rm -f "${zip}.download"
            echo "⚠ Could not download srtm file < $file >"
            continue
        fi
        mv "${zip}.download" "$zip"
    fi

    unzip -o "$zip" "${file}.tif" -d data/srtm
done
