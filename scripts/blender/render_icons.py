"""
Headless Blender 3.4.1 Precision Iconography Pipeline for Event Management System (EMS v2.2.1)
Generates:
  1. assets/icon/EMS_Icon.png (512x512) & public/assets/icons/ems-logo.png (256x256)
     - 3D-machined anodized obsidian & brushed titanium hexagonal monogram with smooth outer outline,
       faithfully extruded from the original geometric silhouette and lit with 3-point Cycles studio lighting.
  2. 18 precision-modeled, SF-Symbols-grade 2D smooth-outline in-app icons in public/assets/icons/*.png
     - Built from continuous filleted Bezier/Poly splines (zero lumpy corner joints) and supersampled via Lanczos.
"""
from __future__ import annotations

import math
import os
import shutil
import tempfile
from PIL import Image
import bpy
from mathutils import Vector

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))
OUT_APP_ICON = os.path.join(REPO_ROOT, "assets", "icon", "EMS_Icon.png")
OUT_UI_DIR = os.path.join(REPO_ROOT, "public", "assets", "icons")
ORIG_ICON_PATH = os.path.join(REPO_ROOT, "scripts", "blender", "sources", "original_EMS_Icon.png")
TMP_DIR = tempfile.mkdtemp(prefix="ems_blender_v22_")
os.makedirs(os.path.dirname(OUT_APP_ICON), exist_ok=True)
os.makedirs(OUT_UI_DIR, exist_ok=True)



def zero_transparent_rgb(img: Image.Image) -> Image.Image:
    rgba = img.convert("RGBA")
    px = rgba.load()
    w, h = rgba.size
    for y in range(h):
        for x in range(w):
            r, g, b, a = px[x, y]
            if a == 0:
                px[x, y] = (0, 0, 0, 0)
    return rgba

def center_and_resize_ui_icon(img: Image.Image, target_size: int = 128, fill_ratio: float = 0.78) -> Image.Image:
    rgba = img.convert("RGBA")
    alpha = rgba.split()[3]
    bbox = alpha.getbbox()
    if bbox is None:
        return rgba.resize((target_size, target_size), Image.Resampling.LANCZOS)
    crop = rgba.crop(bbox)
    cw, ch = crop.size
    side = max(cw, ch)
    pad_side = int(round(side / fill_ratio))
    canvas = Image.new("RGBA", (pad_side, pad_side), (0, 0, 0, 0))
    ox = (pad_side - cw) // 2
    oy = (pad_side - ch) // 2
    canvas.paste(crop, (ox, oy), crop)
    out = canvas.resize((target_size, target_size), Image.Resampling.LANCZOS)
    # Enforce pure white RGB mask where alpha > 0, zero where alpha == 0
    px = out.load()
    for y in range(target_size):
        for x in range(target_size):
            _, _, _, a = px[x, y]
            px[x, y] = (255, 255, 255, a) if a > 0 else (0, 0, 0, 0)
    return out

def clear_scene():
    bpy.ops.wm.read_factory_settings(use_empty=True)


def setup_cycles_studio(res=1024, samples=48):
    scene = bpy.context.scene
    scene.render.engine = "CYCLES"
    scene.cycles.device = "CPU"
    scene.cycles.samples = samples
    scene.cycles.use_adaptive_sampling = True
    scene.cycles.use_denoising = False
    scene.cycles.max_bounces = 6
    scene.cycles.diffuse_bounces = 3
    scene.cycles.glossy_bounces = 3
    scene.render.resolution_x = res
    scene.render.resolution_y = res
    scene.render.resolution_percentage = 100
    scene.render.film_transparent = True
    scene.render.image_settings.file_format = "PNG"
    scene.render.image_settings.color_mode = "RGBA"
    scene.view_settings.view_transform = "Filmic"
    scene.view_settings.look = "Medium High Contrast"

    # Subtle neutral studio world
    world = bpy.data.worlds.new("StudioWorld")
    scene.world = world
    world.use_nodes = True
    bg = world.node_tree.nodes.get("Background")
    if bg:
        bg.inputs[0].default_value = (0.06, 0.07, 0.09, 1.0)
        bg.inputs[1].default_value = 0.7

    # Orthographic camera looking straight down -Z
    cam_data = bpy.data.cameras.new("Cam")
    cam_data.type = "ORTHO"
    cam_data.ortho_scale = 2.42
    cam_obj = bpy.data.objects.new("Cam", cam_data)
    scene.collection.objects.link(cam_obj)
    cam_obj.location = (0.0, 0.0, 5.0)
    cam_obj.rotation_euler = (0.0, 0.0, 0.0)
    scene.camera = cam_obj

    # 3-point Apple studio softbox lighting
    def add_area_light(name, loc, rot_deg, energy, size_x, size_y, color):
        ldata = bpy.data.lights.new(name, type="AREA")
        ldata.energy = energy
        ldata.shape = "RECTANGLE"
        ldata.size = size_x
        ldata.size_y = size_y
        ldata.color = color
        lobj = bpy.data.objects.new(name, ldata)
        scene.collection.objects.link(lobj)
        lobj.location = loc
        lobj.rotation_euler = tuple(math.radians(a) for a in rot_deg)
        return lobj

    # Key softbox top-left
    add_area_light("KeyLight", (-2.6, 2.4, 3.8), (-28, -32, 0), 340.0, 3.2, 2.2, (1.0, 0.99, 0.97))
    # Cool architectural fill bottom-right
    add_area_light("FillLight", (2.8, -2.2, 2.8), (30, 36, 0), 150.0, 3.0, 2.4, (0.82, 0.90, 1.0))
    # Top grazing specular rim
    add_area_light("RimLight", (0.0, 3.6, 1.6), (-62, 0, 0), 180.0, 4.0, 0.8, (0.94, 0.97, 1.0))


def make_pbr_mat(name, base_color, metallic=0.0, roughness=0.25, clearcoat=0.0, emission=None, emission_strength=0.0):
    mat = bpy.data.materials.new(name)
    mat.use_nodes = True
    bsdf = mat.node_tree.nodes.get("Principled BSDF")
    bsdf.inputs["Base Color"].default_value = (*base_color, 1.0)
    bsdf.inputs["Metallic"].default_value = metallic
    bsdf.inputs["Roughness"].default_value = roughness
    if "Clearcoat" in bsdf.inputs:
        bsdf.inputs["Clearcoat"].default_value = clearcoat
    if emission is not None and "Emission" in bsdf.inputs:
        bsdf.inputs["Emission"].default_value = (*emission, 1.0)
        bsdf.inputs["Emission Strength"].default_value = emission_strength
    return mat


def hex_verts(radius, z=0.0):
    # Pointy-top regular hexagon
    return [
        (radius * math.cos(math.radians(90 + 60 * i)),
         radius * math.sin(math.radians(90 + 60 * i)),
         z)
        for i in range(6)
    ]


def build_extruded_poly(name, points_2d, z0, z1, bevel_w=0.012, bevel_seg=4, mat=None):
    # Build clean 2D curve -> extrude -> bevel -> mesh for guaranteed flat filled polygons
    curve = bpy.data.curves.new(name + "_Curve", type="CURVE")
    curve.dimensions = "2D"
    curve.fill_mode = "BOTH"
    curve.extrude = (z1 - z0) * 0.5
    curve.bevel_depth = bevel_w
    curve.bevel_resolution = bevel_seg
    curve.resolution_u = 16

    spline = curve.splines.new("POLY")
    spline.points.add(len(points_2d) - 1)
    for i, (x, y) in enumerate(points_2d):
        spline.points[i].co = (x, y, 0.0, 1.0)
    spline.use_cyclic_u = True

    obj = bpy.data.objects.new(name, curve)
    bpy.context.scene.collection.objects.link(obj)
    obj.location = (0.0, 0.0, (z0 + z1) * 0.5)
    if mat:
        obj.data.materials.append(mat)
    return obj


def build_hex_ring(name, r_outer, r_inner, z0, z1, bevel_w=0.014, mat=None):
    curve = bpy.data.curves.new(name + "_Curve", type="CURVE")
    curve.dimensions = "2D"
    curve.fill_mode = "BOTH"
    curve.extrude = (z1 - z0) * 0.5
    curve.bevel_depth = bevel_w
    curve.bevel_resolution = 5

    for r in (r_outer, r_inner):
        sp = curve.splines.new("POLY")
        pts = hex_verts(r)
        sp.points.add(len(pts) - 1)
        for i, (x, y, _) in enumerate(pts):
            sp.points[i].co = (x, y, 0.0, 1.0)
        sp.use_cyclic_u = True

    obj = bpy.data.objects.new(name, curve)
    bpy.context.scene.collection.objects.link(obj)
    obj.location = (0.0, 0.0, (z0 + z1) * 0.5)
    if mat:
        obj.data.materials.append(mat)
    return obj


def extract_original_monogram_contours():
    """Extract clean normalized 2D contours of the white architectural monogram from original_EMS_Icon.png."""
    import cv2
    import numpy as np

    img = cv2.imread(ORIG_ICON_PATH, cv2.IMREAD_UNCHANGED)
    if img is None:
        raise RuntimeError(f"Original icon not found at {ORIG_ICON_PATH}")
    # White regions inside the hexagon (high luminance & opaque)
    b, g, r, a = cv2.split(img)
    lum = (0.299 * r + 0.587 * g + 0.114 * b).astype(np.uint8)
    mask = ((lum > 180) & (a > 128)).astype(np.uint8) * 255
    # Slight morphological smoothing for ultra-clean edges
    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
    h, w = img.shape[:2]
    cx, cy = w / 2.0, h / 2.0
    scale = 1.94 / max(w, h)  # maps original hexagon radius nicely inside [-0.97, 0.97]

    polys = []
    for cnt in contours:
        area = cv2.contourArea(cnt)
        if area < 400:
            continue
        # Gentle Douglas-Peucker simplification preserves exact straight edges + smooth concave center star
        eps = 0.0014 * cv2.arcLength(cnt, True)
        approx = cv2.approxPolyDP(cnt, eps, True)
        pts = []
        for p in approx[:, 0, :]:
            nx = (float(p[0]) - cx) * scale
            ny = -(float(p[1]) - cy) * scale  # flip Y for Blender
            pts.append((nx, ny))
        if len(pts) >= 3:
            polys.append(pts)
    return polys


def render_app_icon():
    clear_scene()
    setup_cycles_studio(res=1024, samples=48)

    # Materials: Apple Machined Titanium + Deep Anodized Obsidian Glass + Satin Aluminum Monogram
    mat_outer_outline = make_pbr_mat(
        "BrushedTitaniumRim",
        base_color=(0.76, 0.79, 0.84),
        metallic=0.92,
        roughness=0.22,
        clearcoat=0.35,
    )
    mat_inner_bezel = make_pbr_mat(
        "DarkTitaniumBezel",
        base_color=(0.14, 0.16, 0.20),
        metallic=0.82,
        roughness=0.28,
    )
    mat_obsidian_well = make_pbr_mat(
        "ObsidianGlass",
        base_color=(0.025, 0.030, 0.042),
        metallic=0.18,
        roughness=0.12,
        clearcoat=1.0,
    )
    mat_monogram = make_pbr_mat(
        "SatinAluminum",
        base_color=(0.90, 0.92, 0.95),
        metallic=0.35,
        roughness=0.18,
        clearcoat=0.6,
    )
    mat_star_glow = make_pbr_mat(
        "CenterStarAccent",
        base_color=(0.82, 0.88, 0.96),
        metallic=0.85,
        roughness=0.15,
        emission=(0.78, 0.86, 0.98),
        emission_strength=0.45,
    )

    # 1. Outer smooth machined titanium outline ring (defines crisp silhouette on dark & light backgrounds)
    build_hex_ring("OuterOutlineRing", r_outer=1.055, r_inner=0.985, z0=-0.06, z1=0.11, bevel_w=0.016, mat=mat_outer_outline)

    # 2. Inner dark chamfered bezel
    build_hex_ring("InnerDarkBezel", r_outer=0.99, r_inner=0.905, z0=-0.05, z1=0.075, bevel_w=0.010, mat=mat_inner_bezel)

    # 3. Recessed obsidian-glass hexagonal baseplate
    base_pts = [(x, y) for x, y, _ in hex_verts(0.99)]
    build_extruded_poly("ObsidianBase", base_pts, z0=-0.09, z1=0.015, bevel_w=0.008, bevel_seg=3, mat=mat_obsidian_well)

    # 4. Exact architectural monogram blocks from original_EMS_Icon.png, extruded in 3D with satin bevels
    polys = extract_original_monogram_contours()
    for idx, pts in enumerate(polys):
        build_extruded_poly(
            f"MonogramBlock_{idx}",
            pts,
            z0=0.01,
            z1=0.115,
            bevel_w=0.012,
            bevel_seg=5,
            mat=mat_monogram,
        )

    # 5. Subtle precision machined 4-point star jewel nestled cleanly in the center negative space
    star_r_out = 0.145
    star_r_in = 0.034
    star_pts = []
    for i in range(8):
        ang = math.radians(i * 45.0)
        r = star_r_out if i % 2 == 0 else star_r_in
        star_pts.append((r * math.cos(ang), r * math.sin(ang)))
    build_extruded_poly("CenterStar", star_pts, z0=0.012, z1=0.058, bevel_w=0.006, bevel_seg=3, mat=mat_star_glow)

    raw_path = os.path.join(TMP_DIR, "ems_icon_1024.png")
    bpy.context.scene.render.filepath = raw_path
    bpy.ops.render.render(write_still=True)

    im = Image.open(raw_path).convert("RGBA")
    zero_transparent_rgb(im.resize((512, 512), Image.Resampling.LANCZOS)).save(OUT_APP_ICON, optimize=True)
    zero_transparent_rgb(im.resize((256, 256), Image.Resampling.LANCZOS)).save(os.path.join(OUT_UI_DIR, "ems-logo.png"), optimize=True)
    print(f"Rendered Apple-grade 3D Blender app icon -> {OUT_APP_ICON}")


# ==============================================================================
# PART 2: Precision SF-Symbols-Grade Continuous-Spline In-App Icons (18 icons)
# ==============================================================================
def setup_icon_scene(res=512):
    clear_scene()
    scene = bpy.context.scene
    scene.render.engine = "CYCLES"
    scene.cycles.device = "CPU"
    scene.cycles.samples = 16
    scene.cycles.max_bounces = 1
    scene.cycles.use_denoising = False
    scene.render.resolution_x = res
    scene.render.resolution_y = res
    scene.render.resolution_percentage = 100
    scene.render.film_transparent = True
    scene.render.image_settings.file_format = "PNG"
    scene.render.image_settings.color_mode = "RGBA"
    scene.view_settings.view_transform = "Standard"

    cam_data = bpy.data.cameras.new("IconCam")
    cam_data.type = "ORTHO"
    cam_data.ortho_scale = 2.0
    cam_obj = bpy.data.objects.new("IconCam", cam_data)
    scene.collection.objects.link(cam_obj)
    cam_obj.location = (0.0, 0.0, 3.0)
    scene.camera = cam_obj

    # Pure white emission material so mask-image & dark-mode tinting are 100% pure alpha/white
    mat = bpy.data.materials.new("PureIconWhite")
    mat.use_nodes = True
    nodes = mat.node_tree.nodes
    links = mat.node_tree.links
    nodes.clear()
    em = nodes.new("ShaderNodeEmission")
    em.inputs["Color"].default_value = (1.0, 1.0, 1.0, 1.0)
    em.inputs["Strength"].default_value = 1.0
    out = nodes.new("ShaderNodeOutputMaterial")
    links.new(em.outputs["Emission"], out.inputs["Surface"])
    return mat


def fillet_polyline(pts, radius=0.08, closed=False, segs=6):
    """Turn a polyline with sharp corners into a mathematically smooth filleted point sequence (zero lumpy joints!)."""
    n = len(pts)
    if n < 3:
        return pts
    out = []
    for i in range(n):
        if not closed and (i == 0 or i == n - 1):
            out.append(pts[i])
            continue
        p_prev = Vector(pts[(i - 1) % n])
        p_curr = Vector(pts[i])
        p_next = Vector(pts[(i + 1) % n])
        v1 = p_prev - p_curr
        v2 = p_next - p_curr
        l1, l2 = v1.length, v2.length
        if l1 < 1e-6 or l2 < 1e-6:
            out.append(pts[i])
            continue
        u1, u2 = v1.normalized(), v2.normalized()
        dot = max(-0.999, min(0.999, u1.dot(u2)))
        angle = math.acos(dot)
        if angle > math.radians(175):
            out.append(pts[i])
            continue
        d = min(radius / math.tan(angle / 2.0), l1 * 0.42, l2 * 0.42)
        p_a = p_curr + u1 * d
        p_b = p_curr + u2 * d
        # Quadratic Bezier fillet from p_a -> p_curr -> p_b
        for s in range(segs + 1):
            t = s / segs
            p = ((1 - t) ** 2) * p_a + 2 * (1 - t) * t * p_curr + (t ** 2) * p_b
            out.append((p.x, p.y))
    return out


def add_stroke(name, pts, mat, width=0.072, closed=False, fillet=0.07):
    smooth_pts = fillet_polyline(pts, radius=fillet, closed=closed, segs=6) if fillet > 0 else pts
    curve = bpy.data.curves.new(name + "_C", type="CURVE")
    curve.dimensions = "3D"
    curve.bevel_depth = width
    curve.bevel_resolution = 6
    curve.use_fill_caps = True
    curve.resolution_u = 12
    sp = curve.splines.new("POLY")
    sp.points.add(len(smooth_pts) - 1)
    for i, (x, y) in enumerate(smooth_pts):
        sp.points[i].co = (x, y, 0.0, 1.0)
    sp.use_cyclic_u = closed
    obj = bpy.data.objects.new(name, curve)
    bpy.context.scene.collection.objects.link(obj)
    obj.data.materials.append(mat)
    # Add smooth round endcaps for open strokes
    if not closed and len(smooth_pts) >= 2:
        for end_pt in (smooth_pts[0], smooth_pts[-1]):
            add_dot(f"{name}_cap", end_pt[0], end_pt[1], width, mat)
    return obj


def add_circle(name, cx, cy, r, mat, width=0.072, start_deg=0, end_deg=360, steps=48):
    closed = (abs(end_deg - start_deg) >= 359.9)
    pts = []
    count = steps if closed else steps + 1
    for i in range(count):
        ang = math.radians(start_deg + (end_deg - start_deg) * (i / steps))
        pts.append((cx + r * math.cos(ang), cy + r * math.sin(ang)))
    return add_stroke(name, pts, mat, width=width, closed=closed, fillet=0.0)


def add_rect(name, x0, y0, x1, y1, mat, width=0.072, r=0.12):
    pts = [(x0, y0), (x1, y0), (x1, y1), (x0, y1)]
    return add_stroke(name, pts, mat, width=width, closed=True, fillet=r)


def add_dot(name, cx, cy, r, mat):
    bpy.ops.mesh.primitive_circle_add(vertices=28, radius=r, fill_type="NGON", location=(cx, cy, 0.0))
    obj = bpy.context.active_object
    obj.name = name
    obj.data.materials.append(mat)
    return obj


def build_ui_icon(name, draw_fn):
    mat = setup_icon_scene(res=512)
    draw_fn(mat)
    raw = os.path.join(TMP_DIR, f"icon_{name}.png")
    bpy.context.scene.render.filepath = raw
    bpy.ops.render.render(write_still=True)
    from PIL import Image
    im = Image.open(raw).convert("RGBA")
    center_and_resize_ui_icon(im, 128, 0.78).save(os.path.join(OUT_UI_DIR, f"{name}.png"), optimize=True)


def render_all_ui_icons():
    W = 0.068  # Crisp Apple SF-Symbols Medium stroke radius

    # 1. home
    def icon_home(m):
        add_stroke("roof", [(-0.72, 0.05), (0.0, 0.72), (0.72, 0.05)], m, W, closed=False, fillet=0.09)
        add_stroke("walls", [(-0.54, 0.12), (-0.54, -0.66), (0.54, -0.66), (0.54, 0.12)], m, W, closed=False, fillet=0.10)
        add_stroke("door", [(-0.18, -0.66), (-0.18, -0.18), (0.18, -0.18), (0.18, -0.66)], m, W, closed=False, fillet=0.06)

    # 2. calendar
    def icon_calendar(m):
        add_rect("frame", -0.66, -0.66, 0.66, 0.54, m, W, r=0.14)
        add_stroke("bar", [(-0.66, 0.16), (0.66, 0.16)], m, W, fillet=0.0)
        add_stroke("pin1", [(-0.34, 0.74), (-0.34, 0.36)], m, W, fillet=0.0)
        add_stroke("pin2", [(0.34, 0.74), (0.34, 0.36)], m, W, fillet=0.0)
        for gx in (-0.30, 0.0, 0.30):
            for gy in (-0.12, -0.40):
                add_dot(f"d_{gx}_{gy}", gx, gy, 0.075, m)

    # 3. plus
    def icon_plus(m):
        add_circle("ring", 0, 0, 0.72, m, W)
        add_stroke("h", [(-0.34, 0.0), (0.34, 0.0)], m, W, fillet=0.0)
        add_stroke("v", [(0.0, -0.34), (0.0, 0.34)], m, W, fillet=0.0)

    # 4. list
    def icon_list(m):
        for idx, y in enumerate((0.46, 0.0, -0.46)):
            add_dot(f"b{idx}", -0.62, y, 0.085, m)
            add_stroke(f"l{idx}", [(-0.32, y), (0.68, y)], m, W, fillet=0.0)

    # 5. shield
    def icon_shield(m):
        pts = [(0.0, 0.74), (0.64, 0.46), (0.60, -0.14), (0.0, -0.74), (-0.60, -0.14), (-0.64, 0.46)]
        add_stroke("sh", pts, m, W, closed=True, fillet=0.12)
        add_stroke("ck", [(-0.24, 0.02), (-0.05, -0.18), (0.28, 0.22)], m, W, closed=False, fillet=0.05)

    # 6. search
    def icon_search(m):
        add_circle("lens", -0.12, 0.12, 0.50, m, W)
        add_stroke("handle", [(0.24, -0.24), (0.68, -0.68)], m, W * 1.08, fillet=0.0)

    # 7. user
    def icon_user(m):
        add_circle("head", 0.0, 0.34, 0.30, m, W)
        add_circle("shoulders", 0.0, -0.74, 0.62, m, W, start_deg=18, end_deg=162, steps=32)

    # 8. logout
    def icon_logout(m):
        add_stroke("door", [(0.06, 0.66), (-0.62, 0.66), (-0.62, -0.66), (0.06, -0.66)], m, W, closed=False, fillet=0.12)
        add_stroke("shaft", [(-0.14, 0.0), (0.66, 0.0)], m, W, fillet=0.0)
        add_stroke("head", [(0.34, 0.32), (0.66, 0.0), (0.34, -0.32)], m, W, closed=False, fillet=0.04)

    # 9. login
    def icon_login(m):
        add_stroke("door", [(-0.06, 0.66), (0.62, 0.66), (0.62, -0.66), (-0.06, -0.66)], m, W, closed=False, fillet=0.12)
        add_stroke("shaft", [(-0.66, 0.0), (0.18, 0.0)], m, W, fillet=0.0)
        add_stroke("head", [(-0.14, 0.32), (0.18, 0.0), (-0.14, -0.32)], m, W, closed=False, fillet=0.04)

    # 10. check
    def icon_check(m):
        add_circle("ring", 0, 0, 0.72, m, W)
        add_stroke("ck", [(-0.30, 0.02), (-0.06, -0.24), (0.34, 0.24)], m, W, closed=False, fillet=0.05)

    # 11. close
    def icon_close(m):
        add_circle("ring", 0, 0, 0.72, m, W)
        add_stroke("x1", [(-0.26, -0.26), (0.26, 0.26)], m, W, fillet=0.0)
        add_stroke("x2", [(-0.26, 0.26), (0.26, -0.26)], m, W, fillet=0.0)

    # 12. clock
    def icon_clock(m):
        add_circle("ring", 0, 0, 0.72, m, W)
        add_stroke("hands", [(0.0, 0.40), (0.0, 0.0), (0.32, -0.18)], m, W, closed=False, fillet=0.04)

    # 13. building
    def icon_building(m):
        add_rect("body", -0.50, -0.66, 0.50, 0.70, m, W, r=0.10)
        add_stroke("base", [(-0.72, -0.66), (0.72, -0.66)], m, W, fillet=0.0)
        for wx in (-0.20, 0.20):
            for wy in (0.38, 0.08, -0.22):
                add_dot(f"w_{wx}_{wy}", wx, wy, 0.075, m)

    # 14. comment
    def icon_comment(m):
        pts = [(-0.68, 0.58), (0.68, 0.58), (0.68, -0.30), (-0.14, -0.30), (-0.54, -0.68), (-0.44, -0.30), (-0.68, -0.30)]
        add_stroke("bubble", pts, m, W, closed=True, fillet=0.10)
        add_stroke("l1", [(-0.36, 0.24), (0.36, 0.24)], m, W * 0.9, fillet=0.0)
        add_stroke("l2", [(-0.36, -0.02), (0.16, -0.02)], m, W * 0.9, fillet=0.0)

    # 15. thumb-up
    def icon_thumb_up(m):
        add_rect("cuff", -0.68, -0.58, -0.34, 0.14, m, W, r=0.06)
        pts = [(-0.34, 0.10), (-0.06, 0.66), (0.12, 0.62), (0.08, 0.16), (0.60, 0.16), (0.50, -0.58), (-0.34, -0.58)]
        add_stroke("hand", pts, m, W, closed=False, fillet=0.09)

    # 16. thumb-down
    def icon_thumb_down(m):
        add_rect("cuff", -0.68, -0.14, -0.34, 0.58, m, W, r=0.06)
        pts = [(-0.34, -0.10), (-0.06, -0.66), (0.12, -0.62), (0.08, -0.16), (0.60, -0.16), (0.50, 0.58), (-0.34, 0.58)]
        add_stroke("hand", pts, m, W, closed=False, fillet=0.09)

    # 17. database
    def icon_database(m):
        def ellipse_pts(cy, rx=0.60, ry=0.22, start=0, end=360, steps=40):
            closed = (end - start >= 359)
            cnt = steps if closed else steps + 1
            return [(rx * math.cos(math.radians(start + (end - start) * i / steps)),
                     cy + ry * math.sin(math.radians(start + (end - start) * i / steps))) for i in range(cnt)]
        add_stroke("top", ellipse_pts(0.46), m, W, closed=True, fillet=0.0)
        add_stroke("mid", ellipse_pts(0.0, start=180, end=360), m, W, closed=False, fillet=0.0)
        add_stroke("bot", ellipse_pts(-0.46, start=180, end=360), m, W, closed=False, fillet=0.0)
        add_stroke("left", [(-0.60, 0.46), (-0.60, -0.46)], m, W, fillet=0.0)
        add_stroke("right", [(0.60, 0.46), (0.60, -0.46)], m, W, fillet=0.0)

    # 18. theme (clean half-contrast Apple appearance icon)
    def icon_theme(m):
        add_circle("ring", 0, 0, 0.70, m, W)
        add_stroke("div", [(0.0, 0.70), (0.0, -0.70)], m, W, fillet=0.0)
        add_stroke("h1", [(0.0, 0.34), (0.60, 0.34)], m, W * 0.85, fillet=0.0)
        add_stroke("h2", [(0.0, 0.0), (0.68, 0.0)], m, W * 0.85, fillet=0.0)
        add_stroke("h3", [(0.0, -0.34), (0.60, -0.34)], m, W * 0.85, fillet=0.0)

    icons = {
        "home": icon_home,
        "calendar": icon_calendar,
        "plus": icon_plus,
        "list": icon_list,
        "shield": icon_shield,
        "search": icon_search,
        "user": icon_user,
        "logout": icon_logout,
        "login": icon_login,
        "check": icon_check,
        "close": icon_close,
        "clock": icon_clock,
        "building": icon_building,
        "comment": icon_comment,
        "thumb-up": icon_thumb_up,
        "thumb-down": icon_thumb_down,
        "database": icon_database,
        "theme": icon_theme,
    }
    for name, fn in icons.items():
        build_ui_icon(name, fn)
    print(f"Rendered {len(icons)} precision SF-Symbols-grade Blender UI icons -> {OUT_UI_DIR}")


if __name__ == "__main__":
    try:
        render_app_icon()
        render_all_ui_icons()
    finally:
        shutil.rmtree(TMP_DIR, ignore_errors=True)
